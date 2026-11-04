<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\FormLayout;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Models\ClientBranch;
use App\Models\HaccpForm;
use App\Models\HaccpFormHeader;
use App\Models\HaccpRecord;
use App\Services\Forms\LayoutConverter;
use App\Services\Forms\RecordValidator;
use App\Services\Forms\TrendChart;
use App\Services\PortalSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Form workspace (Sprint 7, 02_CLIENT_PORTAL.md): the open branch's records of one form with filters
 * and search, the branch's form header, and the EIB-style print of header + records. Everything here
 * reads and writes the open branch only.
 */
class FormWorkspaceController extends Controller
{
    use RequiresBranch;

    public const array FILTERS = ['all', 'today', 'incomplete', 'nonconforming'];

    /**
     * Periods shown in a trend report's chart.
     */
    public const int TREND_PERIODS = 24;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly LayoutConverter $converter,
        private readonly TrendChart $trendChart,
    ) {}

    public function show(Request $request, HaccpForm $prpForm): View
    {
        $branch = $this->requireBranch($this->portal);
        $filters = $request->validate([
            'filter' => ['nullable', Rule::in(self::FILTERS)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $records = $this->records($branch, $prpForm)
            ->with('author:id,name')
            ->when(($filters['filter'] ?? 'all') === 'today', fn ($query) => $query->whereDate('record_date', today()))
            ->when(($filters['filter'] ?? 'all') === 'incomplete', fn ($query) => $query->where('status', RecordValidator::DRAFT))
            ->when(($filters['filter'] ?? 'all') === 'nonconforming', fn ($query) => $query->where('nonconforming', true))
            ->when($filters['q'] ?? null, fn ($query, string $search) => $query->where('data', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->orderByDesc('record_date')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('portal.prp.workspace', [
            'form' => $prpForm->load('program'),
            'siblings' => $prpForm->program->forms()->active()->get(['id', 'code', 'title', 'eib_code']),
            'fields' => $prpForm->fields(),
            'seedRows' => $this->converter->seedRows($prpForm->layout_type, $prpForm->config),
            'records' => $records,
            'filters' => $filters,
            'header' => $this->header($branch, $prpForm),
            'branch' => $branch,
            'trend' => $prpForm->layout_type === FormLayout::TrendReport ? $this->trend($branch, $prpForm) : null,
        ]);
    }

    public function updateHeader(Request $request, HaccpForm $prpForm): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);

        $rules = collect(HaccpFormHeader::FIELDS)->mapWithKeys(fn (string $field): array => [
            'header.'.$field => in_array($field, HaccpFormHeader::DATE_FIELDS, true) ? ['nullable', 'date_format:Y-m-d'] : ['nullable', 'string', 'max:255'],
        ])->all();

        $request->validate($rules);

        HaccpFormHeader::query()->updateOrCreate(
            ['branch_id' => $branch->id, 'form_id' => $prpForm->id],
            [
                'client_id' => $branch->client_id,
                'header' => collect(HaccpFormHeader::FIELDS)->mapWithKeys(fn (string $field): array => [$field => trim((string) $request->input('header.'.$field)) ?: null])->all(),
                'updated_by' => $this->portal->user()->id,
            ],
        );

        return redirect()->route('portal.prp.forms.show', $prpForm)->with('status', __('prp.record.flash.header_saved'));
    }

    /**
     * The branch's records printed in the EIB layout (A4 landscape), padded with blank rows up to the
     * form's printed row count.
     */
    public function print(Request $request, HaccpForm $prpForm): View
    {
        $branch = $this->requireBranch($this->portal);
        $locale = $request->validate(['lang' => ['nullable', Rule::in(array_keys(config('safora.locales')))]])['lang'] ?? app()->getLocale();
        app()->setLocale($locale);

        return view('portal.prp.print', [
            'form' => $prpForm->load('program'),
            'fields' => $prpForm->fields(),
            'records' => $this->records($branch, $prpForm)->orderBy('record_date')->orderBy('id')->limit(500)->get(),
            'header' => $this->header($branch, $prpForm),
            'branch' => $branch,
            'client' => $this->portal->user()->client,
            'locale' => $locale,
            'rows' => (int) ($prpForm->config['rows'] ?? $prpForm->config['blankRows'] ?? 30),
        ]);
    }

    /**
     * The trend chart over the branch's latest periods (unfiltered, oldest first).
     *
     * @return array<string, mixed>|null
     */
    private function trend(ClientBranch $branch, HaccpForm $form): ?array
    {
        $records = $this->records($branch, $form)
            ->orderByDesc('record_date')
            ->orderByDesc('id')
            ->limit(self::TREND_PERIODS)
            ->get()
            ->reverse();

        return $records->isEmpty() ? null : $this->trendChart->build($form, $records);
    }

    /**
     * @return Builder<HaccpRecord>
     */
    private function records(ClientBranch $branch, HaccpForm $form): Builder
    {
        return HaccpRecord::query()
            ->where('client_id', $branch->client_id)
            ->where('branch_id', $branch->id)
            ->where('form_id', $form->id);
    }

    /**
     * @return array<string, string|null>
     */
    private function header(ClientBranch $branch, HaccpForm $form): array
    {
        return HaccpFormHeader::query()->where('branch_id', $branch->id)->where('form_id', $form->id)->value('header') ?? [];
    }
}
