<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SectorSource;
use App\Models\Client;
use App\Models\Product;
use App\Models\Sector;
use App\Services\Translation\NameText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Extra sectors on top of a client's category sectors (prototype: grantSector / revokeSector and the
 * portal's addOwnSectors / removeOwnSector in 11_ClientCenter.html). Admins grant sectors; the company
 * adds sectors itself from the portal, instantly and without a request, and may remove only those.
 * Category sectors are inherited and cannot be revoked here.
 */
class ClientSectorService
{
    /**
     * Sectors that can still be granted or added: active, not already allowed, and with at least one product
     * the client may see (catalogue products or its own; another client's private products don't count).
     *
     * @return Collection<int, Sector>
     */
    public function grantable(Client $client): Collection
    {
        $allowedIds = $client->allowedSectors()->pluck('id');
        $visible = fn (Builder $query) => $query->active()->visibleTo($client);

        return Sector::query()
            ->where('active', true)
            ->whereNotIn('id', $allowedIds)
            ->whereHas('products', $visible)
            ->withCount(['products' => $visible])
            ->get()
            ->sortBy(fn (Sector $sector): string => $sector->name)
            ->values();
    }

    /**
     * Sectors the company adds itself from the portal (no approval). Returns the sectors actually added.
     *
     * @param  iterable<Sector>  $sectors
     * @return list<Sector>
     */
    public function addByClient(Client $client, iterable $sectors, ?Model $actor = null): array
    {
        $addable = $this->grantable($client)->keyBy('id');
        $added = [];

        foreach ($sectors as $sector) {
            if ($addable->has($sector->getKey())) {
                $client->extraSectors()->attach($sector, ['source' => SectorSource::Added]);
                $added[] = $sector;
            }
        }

        if ($added !== []) {
            $client->logActivity('sectors_added', ['names' => [
                'ar' => implode(__('common.list_separator', [], 'ar'), array_map(fn (Sector $sector): string => $sector->getTranslation('name', 'ar'), $added)),
                'en' => implode(__('common.list_separator', [], 'en'), array_map(fn (Sector $sector): string => $sector->getTranslation('name', 'en'), $added)),
            ]], $actor);
        }

        return $added;
    }

    /**
     * True when the company added this sector itself (only those can be removed from the portal).
     */
    public function isAddedByClient(Client $client, Sector $sector): bool
    {
        return $client->extraSectors()->whereKey($sector->getKey())->wherePivot('source', SectorSource::Added->value)->exists();
    }

    public function grant(Client $client, Sector $sector, ?Model $actor = null): void
    {
        if ($client->allowedSectors()->whereKey($sector->getKey())->exists()) {
            return;
        }

        $client->extraSectors()->attach($sector, ['source' => SectorSource::Granted]);
        $client->logActivity('sector_granted', ['name' => NameText::of($sector)], $actor);
    }

    /**
     * Removes a granted or client-added sector and the client's branch products that are no longer
     * within an allowed sector. Returns how many branch products were removed.
     */
    public function revoke(Client $client, Sector $sector, ?Model $actor = null, string $event = 'sector_revoked'): int
    {
        return DB::transaction(function () use ($client, $sector, $actor, $event): int {
            $client->extraSectors()->detach($sector);

            $allowedIds = $client->allowedSectors()->pluck('id');

            $removed = DB::table('branch_products')
                ->whereIn('branch_id', $client->branches()->select('id'))
                ->whereIn('product_id', Product::query()->whereNotIn('sector_id', $allowedIds)->select('id'))
                ->delete();

            $client->logActivity($removed > 0 ? $event.'_with_products' : $event, [
                'name' => NameText::of($sector),
                'count' => $removed,
            ], $actor);

            return $removed;
        });
    }

    /**
     * Distinct products the client has chosen across its branches.
     */
    public function productCount(Client $client): int
    {
        return DB::table('branch_products')
            ->whereIn('branch_id', $client->branches()->select('id'))
            ->distinct()
            ->count('product_id');
    }
}
