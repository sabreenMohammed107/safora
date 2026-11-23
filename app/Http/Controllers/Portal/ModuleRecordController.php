<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\HaccpModule;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\ClientBranch;
use App\Models\HaccpRecord;
use App\Services\Forms\RecordValidator;
use App\Services\Haccp\BranchLinks;
use App\Services\Haccp\ModuleForms;
use App\Services\PortalSession;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Records of one section of a linked HACCP module in the open branch (Sprint 8): plan sections,
 * control point monitoring and deviations, critical limit readings and traceability tabs. Same rules as
 * form records (RecordValidator); for one-sided limits "within limit" is computed from the reading.
 * Route permissions: records.create / records.edit / records.delete.
 */
class ModuleRecordController extends Controller
{
    use RequiresBranch;

    public const string FLOW_SECTION = 'flow';

    public const int MAX_FLOW_STEPS = 200;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly RecordValidator $validator,
        private readonly ModuleForms $forms,
        private readonly BranchLinks $links,
    ) {}

    public function create(HaccpModule $module, Model $moduleItem, string $section): View
    {
        $this->open($module, $moduleItem, $section);

        return $this->form($module, $moduleItem, $section, new HaccpRecord(['data' => ['date' => today()->toDateString()]]));
    }

    public function store(Request $request, HaccpModule $module, Model $moduleItem, string $section): RedirectResponse
    {
        $branch = $this->open($module, $moduleItem, $section);

        HaccpRecord::create([
            ...$this->validated($request, $module, $moduleItem, $section),
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'module' => $module,
            'ref_id' => $moduleItem->getKey(),
            'section' => $section,
            'created_by' => $this->portal->user()->id,
            'updated_by' => $this->portal->user()->id,
        ]);

        return $this->back($module, $moduleItem, $section, 'prp.record.flash.created');
    }

    public function edit(HaccpModule $module, Model $moduleItem, string $section, HaccpRecord $moduleRecord): View
    {
        $this->open($module, $moduleItem, $section, $moduleRecord);

        return $this->form($module, $moduleItem, $section, $moduleRecord);
    }

    public function update(Request $request, HaccpModule $module, Model $moduleItem, string $section, HaccpRecord $moduleRecord): RedirectResponse
    {
        $this->open($module, $moduleItem, $section, $moduleRecord);

        $moduleRecord->update([
            ...$this->validated($request, $module, $moduleItem, $section),
            'updated_by' => $this->portal->user()->id,
        ]);

        return $this->back($module, $moduleItem, $section, 'prp.record.flash.updated');
    }

    public function destroy(HaccpModule $module, Model $moduleItem, string $section, HaccpRecord $moduleRecord): RedirectResponse
    {
        $this->open($module, $moduleItem, $section, $moduleRecord);

        $moduleRecord->delete();

        return $this->back($module, $moduleItem, $section, 'prp.record.flash.deleted');
    }

    /**
     * Saves the plan's flow diagram in one go from the infographic editor: posted steps are kept in
     * their order (renumbered 1…n), steps without an id are created and the section's steps that are
     * no longer posted are deleted. Adding and removing steps need records.create / records.delete.
     */
    public function sync(Request $request, HaccpModule $module, Model $moduleItem, string $section): RedirectResponse
    {
        abort_unless($module === HaccpModule::Plan && $section === self::FLOW_SECTION, 404);
        $branch = $this->open($module, $moduleItem, $section);

        $steps = json_decode((string) $request->input('steps'), true);

        if (! is_array($steps) || ! array_is_list($steps) || count($steps) > self::MAX_FLOW_STEPS) {
            throw ValidationException::withMessages(['steps' => __('modules.flow_diagram.invalid')]);
        }

        $existing = HaccpRecord::query()
            ->where('branch_id', $branch->id)->where('module', $module)->where('ref_id', $moduleItem->getKey())->where('section', $section)
            ->get()->keyBy('id');
        $fields = $this->forms->fields($module, $moduleItem, $section);
        $rows = [];

        foreach ($steps as $index => $step) {
            $id = is_array($step) && is_numeric($step['id'] ?? null) ? (int) $step['id'] : null;
            abort_if($id !== null && ! $existing->has($id), 404);

            try {
                $validated = $this->validator->validate($fields, [...(is_array($step['data'] ?? null) ? $step['data'] : []), 'no' => $index + 1]);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages(['steps' => __('modules.flow_diagram.step_error', ['no' => $index + 1, 'message' => $exception->validator->errors()->first()])]);
            }

            $rows[] = ['id' => $id, 'values' => $validated];
        }

        $kept = array_filter(array_column($rows, 'id'));
        $removed = $existing->except($kept);
        abort_if(count($kept) !== count(array_unique($kept)), 422);
        abort_if(count($rows) > count($kept) && Gate::denies('records.create'), 403);
        abort_if($removed->isNotEmpty() && Gate::denies('records.delete'), 403);

        $userId = $this->portal->user()->id;

        DB::transaction(function () use ($rows, $existing, $removed, $branch, $module, $moduleItem, $section, $userId): void {
            $removed->each->delete();

            foreach ($rows as $row) {
                if ($row['id'] !== null) {
                    $record = $existing->get($row['id']);
                    $record->fill($row['values']);

                    if ($record->isDirty()) {
                        $record->fill(['updated_by' => $userId])->save();
                    }

                    continue;
                }

                HaccpRecord::create([
                    ...$row['values'],
                    'client_id' => $branch->client_id,
                    'branch_id' => $branch->id,
                    'module' => $module,
                    'ref_id' => $moduleItem->getKey(),
                    'section' => $section,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }
        });

        return $this->back($module, $moduleItem, $section, 'modules.flow_diagram.saved');
    }

    /**
     * The section must exist, the item be linked to the open branch, and a given record belong to that
     * branch, item and section.
     */
    private function open(HaccpModule $module, Model $item, string $section, ?HaccpRecord $record = null): ClientBranch
    {
        $branch = $this->requireBranch($this->portal);

        abort_unless(in_array($section, $module->sections(), true), 404);
        abort_unless($this->links->isLinked($branch, $module, $item), 404);
        abort_if($record !== null && ! ($record->branch_id === $branch->id && $record->module === $module
            && $record->ref_id === $item->getKey() && $record->section === $section), 404);

        return $branch;
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, HaccpModule $module, Model $item, string $section): array
    {
        $fields = $this->forms->fields($module, $item, $section);
        $input = $request->input('data');
        $input = is_array($input) ? $input : [];
        $limit = $this->forms->limitOf($module, $item);
        $hasCheck = collect($fields)->contains('key', 'ok') && collect($fields)->contains('key', 'value');

        if ($limit !== null && $hasCheck && is_numeric($input['value'] ?? null)) {
            $conforms = $limit->conforms((float) $input['value']);
            $input['ok'] = $conforms === null ? ($input['ok'] ?? null) : ($conforms ? 'pass' : 'fail');
        }

        return $this->validator->validate($fields, $input);
    }

    private function form(HaccpModule $module, Model $item, string $section, HaccpRecord $record): View
    {
        return view('portal.haccp.record-form', [
            'module' => $module,
            'item' => $item,
            'section' => $section,
            'sectionLabel' => $this->forms->sectionLabel($module, $section),
            'fields' => $this->forms->fields($module, $item, $section),
            'record' => $record,
            'limit' => $this->forms->limitOf($module, $item),
            'forms' => $this->forms,
        ]);
    }

    private function back(HaccpModule $module, Model $item, string $section, string $message): RedirectResponse
    {
        return redirect()->route('portal.haccp.show', [$module, $item, $section])->with('status', __($message));
    }
}
