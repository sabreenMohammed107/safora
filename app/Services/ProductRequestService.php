<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\RequestStatus;
use App\Models\Admin;
use App\Models\ClientBranch;
use App\Models\ClientRequest;
use App\Models\ClientUser;
use App\Models\Product;
use App\Models\Sector;
use App\Services\Translation\NameText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Request a product that is not listed" (Sprint 8, prototype submitProductRequest / applyDecision): a
 * branch asks, a SAFORA admin approves or rejects. Approving creates the product — private to the
 * client or in the shared catalog — grants its sector if the client lacks it, and adds the product to
 * the branch that asked (01_ADMIN.md · الطلبات).
 */
class ProductRequestService
{
    public const string SCOPE_PRIVATE = 'private';

    public const string SCOPE_CATALOG = 'catalog';

    public function __construct(
        private readonly ClientSectorService $sectors,
        private readonly Notifier $notifier,
    ) {}

    /**
     * @param  array{name: string, sector_id: int, description: string, reason: string}  $payload
     */
    public function submit(ClientUser $user, ClientBranch $branch, array $payload): ClientRequest
    {
        $request = ClientRequest::create([
            'client_id' => $user->client_id,
            'branch_id' => $branch->id,
            'type' => ClientRequest::TYPE_PRODUCT,
            'payload' => $payload,
            'requested_by' => $user->id,
        ]);

        $user->client->logActivity('product_requested', ['name' => $payload['name'], 'branch' => NameText::of($branch)], $user);
        $this->notifier->productRequested($request);

        return $request;
    }

    /**
     * @param  array{name_ar: string, name_en: ?string, sector_id: int, scope: string, note: ?string}  $decision
     *
     * @throws ValidationException when the request was already decided
     */
    public function approve(ClientRequest $request, Admin $admin, array $decision): Product
    {
        $product = DB::transaction(function () use ($request, $admin, $decision): Product {
            $request = $this->lockPending($request);
            $client = $request->client;
            $sector = Sector::query()->findOrFail($decision['sector_id']);

            $this->sectors->grant($client, $sector, $admin);

            $product = Product::create([
                'code' => $this->nextCode(),
                'sector_id' => $sector->id,
                'client_id' => $decision['scope'] === self::SCOPE_PRIVATE ? $client->id : null,
                'name' => array_filter(['ar' => $decision['name_ar'], 'en' => $decision['name_en'] ?? ''], fn (string $name): bool => $name !== ''),
                'active' => true,
            ]);

            $branch = $request->branch ?? $client->branches()->orderBy('id')->first();
            $branch?->products()->syncWithoutDetaching([$product->id]);

            $request->update([
                'status' => RequestStatus::Approved,
                'reviewed_by' => $admin->is_developer ? null : $admin->id,
                'reviewed_at' => now(),
                'review_note' => $decision['note'] ?: null,
                'product_id' => $product->id,
            ]);

            $client->logActivity('product_request_approved', [
                'name' => ['ar' => $decision['name_ar'], 'en' => (string) ($decision['name_en'] ?? '')],
                'branch' => NameText::of($branch),
                'scope' => ['ar' => __('requests.scopes.'.$decision['scope'], [], 'ar'), 'en' => __('requests.scopes.'.$decision['scope'], [], 'en')],
            ], $admin);

            return $product;
        });

        $this->notifier->productRequestDecided($request->refresh(), approved: true);

        return $product;
    }

    /**
     * @throws ValidationException when the request was already decided
     */
    public function reject(ClientRequest $request, Admin $admin, string $note): void
    {
        DB::transaction(function () use ($request, $admin, $note): void {
            $request = $this->lockPending($request);

            $request->update([
                'status' => RequestStatus::Rejected,
                'reviewed_by' => $admin->is_developer ? null : $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            $request->client->logActivity('product_request_rejected', ['name' => $request->payload['name'], 'note' => $note], $admin);
        });

        $this->notifier->productRequestDecided($request->refresh(), approved: false);
    }

    /**
     * Next code of a product added from a request: CPR-0001, CPR-0002, …
     */
    public function nextCode(): string
    {
        $highest = Product::query()->where('code', 'like', 'CPR-%')->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 4))
            ->max() ?? 0;

        return sprintf('CPR-%04d', $highest + 1);
    }

    private function lockPending(ClientRequest $request): ClientRequest
    {
        $locked = ClientRequest::query()->lockForUpdate()->findOrFail($request->id);

        if (! $locked->isPending()) {
            throw ValidationException::withMessages(['request' => __('requests.flash.already_decided')]);
        }

        return $locked;
    }
}
