<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Models\HaccpProgramCustom;
use App\Models\HaccpProgramGroup;
use App\Models\HaccpProgramRevision;
use App\Models\HaccpRecord;
use App\Services\Haccp\ProgramContent;
use App\Services\PortalSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Client "PRP programs" (Sprint 7, 02_CLIENT_PORTAL.md): the active programs by group with counters,
 * a search over programs and forms (name, code or EIB code), and each program's page. A company sees the
 * groups linked to its client sector (admin/haccp/program-sectors), with every active form of their active
 * programs; what it saved under a group that is no longer linked is kept but not shown. Counters follow the open branch,
 * or every branch of the company in the owner's "all branches" view.
 */
class PrpController extends Controller
{
    public function __construct(private readonly PortalSession $portal) {}

    public function index(Request $request): View
    {
        $search = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));
        $client = $this->portal->user()->client;

        $groups = HaccpProgramGroup::query()
            ->with(['programs' => fn ($query) => $query->active()->visibleTo($client)->withCount(['forms' => fn ($forms) => $forms->active()])])
            ->orderBy('sort_order')
            ->get();
        $programIds = $groups->flatMap(fn (HaccpProgramGroup $group) => $group->programs->modelKeys())->all();

        $customs = HaccpProgramCustom::query()->where('client_id', $client->id)->whereIn('program_id', $programIds)->get()->keyBy('program_id');
        $recordsByProgram = $this->records()
            ->join('haccp_forms', 'haccp_forms.id', '=', 'haccp_records.form_id')
            ->whereIn('haccp_forms.program_id', $programIds)
            ->selectRaw('haccp_forms.program_id, count(*) as total, sum(haccp_records.open_nc) as open_nc')
            ->groupBy('haccp_forms.program_id')
            ->get()
            ->keyBy('program_id');

        return view('portal.prp.index', [
            'groups' => $groups,
            'customs' => $customs,
            'recordsByProgram' => $recordsByProgram,
            'search' => $search,
            'matches' => $search !== '' ? $this->search($search) : null,
            'counters' => [
                'customized' => $customs->count(),
                'reviewed' => $customs->filter->isReviewed()->count(),
                'with_records' => $recordsByProgram->count(),
                'open_nc' => (int) $recordsByProgram->sum('open_nc'),
            ],
        ]);
    }

    public function show(HaccpProgram $prpProgram): View
    {
        $clientId = $this->portal->user()->client_id;
        $custom = HaccpProgramCustom::query()->where('client_id', $clientId)->where('program_id', $prpProgram->id)->first();
        $forms = $prpProgram->forms()->active()->get();

        $recordCounts = $this->records()
            ->whereIn('form_id', $forms->modelKeys())
            ->selectRaw('form_id, count(*) as total, sum(open_nc) as open_nc')
            ->groupBy('form_id')
            ->get()
            ->keyBy('form_id');

        return view('portal.prp.show', [
            'program' => $prpProgram->load('group'),
            'custom' => $custom,
            'content' => ProgramContent::for($prpProgram, $custom),
            'forms' => $forms,
            'recordCounts' => $recordCounts,
            'revisions' => HaccpProgramRevision::query()->where('client_id', $clientId)->where('program_id', $prpProgram->id)->latest('id')->limit(20)->get(),
        ]);
    }

    /**
     * Records of the open branch, or of the whole company in the "all branches" view.
     *
     * @return Builder<HaccpRecord>
     */
    private function records(): Builder
    {
        return HaccpRecord::query()
            ->where('haccp_records.client_id', $this->portal->user()->client_id)
            ->when($this->portal->currentBranch(), fn ($query, $branch) => $query->where('haccp_records.branch_id', $branch->id))
            ->when($this->portal->isAllBranches(), fn ($query) => $query->whereIn('haccp_records.branch_id', $this->portal->branches()->modelKeys()));
    }

    /**
     * Active forms whose code, EIB code or title — or whose program's code or name — matches.
     *
     * @return Collection<int, HaccpForm>
     */
    private function search(string $search): Collection
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';

        return HaccpForm::query()
            ->active()
            ->whereHas('program', fn ($program) => $program->active()->visibleTo($this->portal->user()->client))
            ->where(fn ($query) => $query
                ->where('code', 'like', $like)->orWhere('eib_code', 'like', $like)
                ->orWhere('title->ar', 'like', $like)->orWhere('title->en', 'like', $like)
                ->orWhereHas('program', fn ($program) => $program->where('code', 'like', $like)
                    ->orWhere('name->ar', 'like', $like)->orWhere('name->en', 'like', $like)))
            ->with('program')
            ->orderBy('code')
            ->limit(50)
            ->get();
    }
}
