<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BillingCycle;
use App\Enums\ClientSource;
use App\Enums\ClientStatus;
use App\Enums\ClientUserRole;
use App\Models\Admin;
use App\Models\Agent;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\ClientRole;
use App\Models\Plan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Creates a pending client with its main branch and owner (company manager) login, stores its
 * documents on the private disk and records it in the client's activity log. Clients come from
 * the public registration form or from an admin; both wait for the same review.
 */
class ClientRegistrationService
{
    public const string DOCUMENT_DISK = 'local';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Notifier $notifier,
    ) {}

    /**
     * Self-registration from the public website: the owner chose their own password.
     *
     * @param  array{company: string, sector_category_id: int|string, contact_name: string, phone: string, email: string, cr_number: string}  $data
     * @param  list<UploadedFile>  $documents
     */
    public function register(array $data, string $password, array $documents = [], ?Agent $referredBy = null, ?BillingCycle $cycle = null): Client
    {
        // A registration through an active agent's referral link (/r/{code}) belongs to that agent.
        $referredBy = $referredBy?->active ? $referredBy : null;

        return $this->create(
            $data,
            $password,
            $documents,
            $referredBy ? ClientSource::Agent : ClientSource::Website,
            temporaryPassword: false,
            // The company chooses its billing cycle on the HACCP plan; the admin confirms or changes both on approval.
            extra: [
                'agent_id' => $referredBy?->getKey(),
                'requested_plan_id' => $cycle ? Plan::query()->where('code', Plan::HACCP)->value('id') : null,
                'requested_cycle' => $cycle,
            ],
            afterCreate: function (Client $client) use ($referredBy): void {
                $referredBy
                    ? $client->logActivity('registered_via_agent', ['agent' => $referredBy->name], actorName: $client->contact_name)
                    : $client->logActivity('registered', actorName: $client->contact_name);
                $this->audit->record('registered', $client, $referredBy ? ['agent' => $referredBy->code] : [], actorName: $client->contact_name);
                $this->notifier->clientRegistered($client);
            },
        );
    }

    /**
     * A client added by an admin from the client center. It lands as pending like a website registration;
     * the owner's password is temporary and must be changed at first sign-in.
     *
     * @param  array{company: string, sector_category_id: int|string, contact_name: string, phone: string, email: string, cr_number: string}  $data
     * @param  list<UploadedFile>  $documents
     */
    public function createByAdmin(array $data, string $password, Admin $admin, array $documents = [], ?Agent $forAgent = null): Client
    {
        return $this->create(
            $data,
            $password,
            $documents,
            $forAgent ? ClientSource::Agent : ClientSource::Admin,
            temporaryPassword: true,
            extra: ['agent_id' => $forAgent?->getKey()],
            afterCreate: function (Client $client) use ($admin): void {
                $client->logActivity('created_by_admin', ['name' => $admin->name], $admin);
            },
        );
    }

    /**
     * A client added by an agent from the agent dashboard, with the plan and billing cycle the agent asks for.
     * It lands as pending; only an admin approves it (the request pre-fills the approval form).
     *
     * @param  array{company: string, sector_category_id: int|string, contact_name: string, phone: string, email: string, cr_number: string}  $data
     * @param  list<UploadedFile>  $documents
     */
    public function createByAgent(array $data, string $password, Agent $agent, ?Plan $requestedPlan, ?BillingCycle $requestedCycle, array $documents = []): Client
    {
        return $this->create(
            $data,
            $password,
            $documents,
            ClientSource::Agent,
            temporaryPassword: true,
            extra: [
                'agent_id' => $agent->getKey(),
                'requested_plan_id' => $requestedPlan?->getKey(),
                'requested_cycle' => $requestedCycle,
            ],
            afterCreate: function (Client $client) use ($agent): void {
                $client->logActivity('created_by_agent', ['name' => $agent->name], $agent);
                $this->notifier->clientRegistered($client);
            },
        );
    }

    /**
     * @param  array{company: string, sector_category_id: int|string, contact_name: string, phone: string, email: string, cr_number: string}  $data
     * @param  list<UploadedFile>  $documents
     * @param  array<string, mixed>  $extra
     * @param  callable(Client): void  $afterCreate
     */
    private function create(array $data, string $password, array $documents, ClientSource $source, bool $temporaryPassword, array $extra, callable $afterCreate): Client
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($data, $password, $documents, $source, $temporaryPassword, $extra, $afterCreate, &$storedPaths): Client {
                $client = Client::create([
                    ...$data,
                    ...$extra,
                    'status' => ClientStatus::Pending,
                    'source' => $source,
                    'registered_at' => now(),
                ]);

                $client->branches()->create([
                    'code' => $client->nextBranchCode(),
                    'name' => __('portal.main_branch'),
                    'manager' => $client->contact_name,
                    'phone' => $client->phone,
                    'active' => true,
                ]);

                ClientRole::createDefaultsFor($client);

                $owner = $client->users()->make([
                    'name' => $client->contact_name,
                    'email' => $client->email,
                    'role' => ClientUserRole::Owner,
                    'locale' => app()->getLocale(),
                    'active' => true,
                ]);
                $temporaryPassword ? $owner->assignTemporaryPassword($password) : $owner->assignOwnPassword($password);
                $owner->save();

                foreach ($documents as $file) {
                    $storedPaths[] = $path = $this->storeDocument($client, $file);

                    $client->documents()->create([
                        'type' => ClientDocument::TYPE_REGISTRATION,
                        'original_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'mime_type' => $file->getMimeType() ?? 'application/octet-stream',
                        'size' => $file->getSize(),
                    ]);
                }

                $afterCreate($client);

                return $client;
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DOCUMENT_DISK)->delete($storedPaths);

            throw $exception;
        }
    }

    private function storeDocument(Client $client, UploadedFile $file): string
    {
        $path = $file->store("clients/{$client->getKey()}/documents", self::DOCUMENT_DISK);

        if ($path === false) {
            throw new RuntimeException("Unable to store document [{$file->getClientOriginalName()}].");
        }

        return $path;
    }
}
