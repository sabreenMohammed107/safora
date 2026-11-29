<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ClientSource;
use App\Enums\ClientStatus;
use App\Enums\ClientUserRole;
use App\Models\Admin;
use App\Models\Client;
use App\Models\ClientDocument;
use App\Models\ClientRole;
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

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Self-registration from the public website: the owner chose their own password.
     *
     * @param  array{company: string, sector_category_id: int|string, contact_name: string, phone: string, email: string, cr_number: string}  $data
     * @param  list<UploadedFile>  $documents
     */
    public function register(array $data, string $password, array $documents = []): Client
    {
        return $this->create($data, $password, $documents, ClientSource::Website, temporaryPassword: false, afterCreate: function (Client $client): void {
            $client->logActivity('registered', actorName: $client->contact_name);
            $this->audit->record('registered', $client, actorName: $client->contact_name);
        });
    }

    /**
     * A client added by an admin from the client center. It lands as pending like a website registration;
     * the owner's password is temporary and must be changed at first sign-in.
     *
     * @param  array{company: string, sector_category_id: int|string, contact_name: string, phone: string, email: string, cr_number: string}  $data
     * @param  list<UploadedFile>  $documents
     */
    public function createByAdmin(array $data, string $password, Admin $admin, array $documents = []): Client
    {
        return $this->create($data, $password, $documents, ClientSource::Admin, temporaryPassword: true, afterCreate: function (Client $client) use ($admin): void {
            $client->logActivity('created_by_admin', ['name' => $admin->name], $admin);
        });
    }

    /**
     * @param  array{company: string, sector_category_id: int|string, contact_name: string, phone: string, email: string, cr_number: string}  $data
     * @param  list<UploadedFile>  $documents
     * @param  callable(Client): void  $afterCreate
     */
    private function create(array $data, string $password, array $documents, ClientSource $source, bool $temporaryPassword, callable $afterCreate): Client
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($data, $password, $documents, $source, $temporaryPassword, $afterCreate, &$storedPaths): Client {
                $client = Client::create([
                    ...$data,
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
