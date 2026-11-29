<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Sector;
use App\Services\ClientSectorService;
use App\Services\PortalSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * "إضافة قطاع" on the products screen (11_ClientCenter addOwnSectors / removeOwnSector): the company
 * manager adds sectors to the account instantly, without a request, and may remove the ones the company
 * added itself (their products leave the branches). Sectors granted by SAFORA or inherited from the
 * category are not removable here.
 */
class ClientSectorController extends Controller
{
    public function __construct(
        private readonly PortalSession $portal,
        private readonly ClientSectorService $sectors,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $this->portal->user();
        abort_unless($user->isOwner(), 403);

        $addableKeys = $this->sectors->grantable($user->client)->pluck('key')->all();
        $data = $request->validate([
            'sectors' => ['required', 'array', 'min:1', 'max:50'],
            'sectors.*' => ['string', 'distinct', Rule::in($addableKeys)],
        ], [], ['sectors' => __('products.sectors_field'), 'sectors.*' => __('products.sectors_field')]);

        $added = $this->sectors->addByClient($user->client, Sector::query()->whereIn('key', $data['sectors'])->orderBy('key')->get(), $user);

        return redirect()->route('portal.products.index', ['sector' => $added[0]->key ?? null])
            ->with('status', trans_choice('products.flash.sectors_added', count($added), ['count' => count($added)]));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $this->portal->user();
        abort_unless($user->isOwner(), 403);

        $sector = Sector::query()->where('key', $request->string('sector')->value())->firstOrFail();
        abort_unless($this->sectors->isAddedByClient($user->client, $sector), 404);

        $removed = $this->sectors->revoke($user->client, $sector, $user, 'sector_removed');

        return redirect()->route('portal.products.index')
            ->with('status', __('products.flash.sector_removed', ['name' => $sector->name, 'count' => $removed]));
    }
}
