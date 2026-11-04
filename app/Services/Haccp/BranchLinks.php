<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Enums\HaccpModule;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\HaccpBranchLink;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

/**
 * Links between a branch and the HACCP libraries (Sprint 8, 02_CLIENT_PORTAL.md): a client sees the
 * active library rows of its allowed sectors and links the ones each branch uses. Linking a HACCP plan
 * fills the branch's 13 sections from the template once. Unlinking keeps the branch's records.
 */
class BranchLinks
{
    public function __construct(private readonly ModuleSeeder $seeder) {}

    /**
     * Library rows of the module within the client's allowed sectors.
     *
     * @return Collection<int, Model>
     */
    public function available(Client $client, HaccpModule $module): Collection
    {
        $allowed = $this->allowedSectors($client);

        return $module->query()->get()
            ->filter(fn (Model $item): bool => array_intersect($module->sectorsOf($item), $allowed) !== [])
            ->values();
    }

    public function isAvailable(Client $client, HaccpModule $module, Model $item): bool
    {
        return array_intersect($module->sectorsOf($item), $this->allowedSectors($client)) !== [];
    }

    /**
     * Ids of the module's rows linked to the branch.
     *
     * @return BaseCollection<int, int>
     */
    public function linkedIds(ClientBranch $branch, HaccpModule $module): BaseCollection
    {
        return HaccpBranchLink::query()
            ->where('branch_id', $branch->id)
            ->where('type', $module)
            ->pluck('ref_id');
    }

    public function isLinked(ClientBranch $branch, HaccpModule $module, Model $item): bool
    {
        return HaccpBranchLink::query()
            ->where('branch_id', $branch->id)
            ->where('type', $module)
            ->where('ref_id', $item->getKey())
            ->exists();
    }

    /**
     * Links the item to the branch; a HACCP plan is then filled from its template (first time only).
     * Returns how many template records were created.
     */
    public function link(ClientBranch $branch, HaccpModule $module, Model $item, ClientUser $user): int
    {
        return DB::transaction(function () use ($branch, $module, $item, $user): int {
            HaccpBranchLink::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'type' => $module, 'ref_id' => $item->getKey()],
                ['client_id' => $branch->client_id, 'linked_by' => $user->id],
            );

            return $this->seeder->seed($branch, $module, $item, $user);
        });
    }

    public function unlink(ClientBranch $branch, HaccpModule $module, Model $item): void
    {
        HaccpBranchLink::query()
            ->where('branch_id', $branch->id)
            ->where('type', $module)
            ->where('ref_id', $item->getKey())
            ->delete();
    }

    /**
     * Sector keys of the products chosen for the branch (to point out the rows that match them).
     *
     * @return list<string>
     */
    public function branchProductSectors(ClientBranch $branch): array
    {
        return $branch->products()->with('sector:id,key')->get()->pluck('sector.key')->unique()->values()->all();
    }

    /**
     * @return list<string>
     */
    public function allowedSectors(Client $client): array
    {
        return $client->allowedSectors()->pluck('key')->all();
    }
}
