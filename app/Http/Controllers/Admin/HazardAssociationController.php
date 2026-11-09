<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HazardAssociationRequest;
use App\Models\Hazard;
use App\Models\HazardAssociation;
use Illuminate\Http\RedirectResponse;

/**
 * Where a hazard is expected (sector, optional product and step type, default S × L), managed from the
 * hazard's edit screen. Routes are scoped, so an association only opens under its own hazard.
 */
class HazardAssociationController extends Controller
{
    public function store(HazardAssociationRequest $request, Hazard $hazard): RedirectResponse
    {
        $hazard->associations()->create($request->associationData());

        return $this->back($hazard, __('hazards.flash.association_created'));
    }

    public function update(HazardAssociationRequest $request, Hazard $hazard, HazardAssociation $association): RedirectResponse
    {
        $association->update($request->associationData());

        return $this->back($hazard, __('hazards.flash.association_saved'));
    }

    public function destroy(Hazard $hazard, HazardAssociation $association): RedirectResponse
    {
        $association->delete();

        return $this->back($hazard, __('hazards.flash.association_deleted'));
    }

    private function back(Hazard $hazard, string $message): RedirectResponse
    {
        return redirect()->to(route('admin.haccp.hazards.edit', $hazard).'#associations')->with('status', $message);
    }
}
