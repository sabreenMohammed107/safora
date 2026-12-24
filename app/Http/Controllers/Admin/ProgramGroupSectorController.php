<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProgramGroupSectorRequest;
use App\Models\HaccpProgramGroup;
use App\Models\Sector;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * HACCP center: which client sectors each PRP group applies to (many to many), edited as one matrix.
 */
class ProgramGroupSectorController extends Controller
{
    public function index(): View
    {
        return view('admin.haccp.program-sectors', [
            'groups' => HaccpProgramGroup::query()->with('sectors:id')->withCount('programs')->orderBy('sort_order')->get(),
            'sectors' => Sector::query()->orderBy('key')->get(),
        ]);
    }

    public function update(ProgramGroupSectorRequest $request, AuditLogger $audit): RedirectResponse
    {
        $links = $request->links();

        DB::transaction(function () use ($links, $audit): void {
            foreach (HaccpProgramGroup::query()->with('sectors:id')->get() as $group) {
                $changes = $group->sectors()->sync($links[$group->getKey()] ?? []);

                if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                    $audit->record('program_sectors_updated', $group, [
                        'attached' => Sector::query()->whereKey($changes['attached'])->pluck('key')->all(),
                        'detached' => Sector::query()->whereKey($changes['detached'])->pluck('key')->all(),
                    ]);
                }
            }
        });

        return redirect()->route('admin.haccp.program-sectors.index')->with('status', __('haccp.program_sectors.saved'));
    }
}
