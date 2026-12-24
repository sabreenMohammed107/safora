<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ClientPermission;
use App\Enums\ViolationStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ViolationRequest;
use App\Models\ClientUser;
use App\Models\Violation;
use App\Services\PortalSession;
use App\Services\ViolationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Portal «المخالفات»: employees with `violations.report` report a violation in the open branch; users with
 * `violations.manage` (owners, branch managers) see the branch's violations and record the corrective
 * action. Reporters only see their own reports.
 */
class ViolationController extends Controller
{
    public function __construct(private readonly ViolationService $violations) {}

    public function index(Request $request, PortalSession $portal): View
    {
        $user = $this->viewer($portal);
        $branchIds = $portal->currentBranch() ? [$portal->currentBranch()->id] : $user->accessibleBranches()->pluck('id')->all();
        $status = ViolationStatus::tryFrom($request->string('status')->value());
        $visible = $this->violations->visibleTo($user, $branchIds);

        return view('portal.violations.index', [
            'violations' => (clone $visible)->with(['branch', 'reporter'])
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest('occurred_at')->latest('id')
                ->paginate(20)->withQueryString(),
            'counts' => [
                'all' => (clone $visible)->count(),
                'open' => (clone $visible)->where('status', ViolationStatus::Open)->count(),
                'closed' => (clone $visible)->where('status', ViolationStatus::Closed)->count(),
                'month' => (clone $visible)->where('occurred_at', '>=', now()->startOfMonth())->count(),
            ],
            'status' => $status,
            'canReport' => $user->hasPermission(ClientPermission::ViolationsReport),
            'branchOpen' => $portal->currentBranch() !== null,
            'managing' => $user->hasPermission(ClientPermission::ViolationsManage),
        ]);
    }

    public function create(PortalSession $portal): View|RedirectResponse
    {
        $branch = $portal->currentBranch();

        if ($branch === null) {
            return redirect()->route('portal.violations.index')->with('error', __('violations.choose_branch'));
        }

        return view('portal.violations.create', ['branch' => $branch]);
    }

    public function store(ViolationRequest $request, PortalSession $portal): RedirectResponse
    {
        $branch = $portal->currentBranch();

        if ($branch === null) {
            return redirect()->route('portal.violations.index')->with('error', __('violations.choose_branch'));
        }

        $violation = $this->violations->report($portal->user(), $branch, $request->violationData(), $request->mediaFiles());

        return redirect()->route('portal.violations.show', $violation)->with('status', __('violations.reported', ['code' => $violation->code]));
    }

    public function show(Violation $violation, PortalSession $portal): View
    {
        $user = $portal->user();
        abort_unless($this->violations->canView($user, $violation), 404);

        return view('portal.violations.show', [
            'violation' => $violation->load(['branch', 'reporter', 'resolver']),
            'canManage' => $this->violations->canManage($user, $violation),
        ]);
    }

    public function media(Violation $violation, int $index, PortalSession $portal): BinaryFileResponse
    {
        abort_unless($this->violations->canView($portal->user(), $violation), 404);
        $file = $violation->media[$index] ?? abort(404);
        $disk = Storage::disk(Violation::DISK);
        abort_unless($disk->exists($file['path']), 404);

        return response()->file($disk->path($file['path']), [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'inline; filename="'.addcslashes($file['name'], '"\\').'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function resolve(Request $request, Violation $violation, PortalSession $portal): RedirectResponse
    {
        $user = $portal->user();
        abort_unless($this->violations->canManage($user, $violation), 404);

        $data = $request->validate(
            ['corrective_action' => ['required', 'string', 'max:5000']],
            attributes: ['corrective_action' => __('violations.fields.corrective_action')],
        );

        $closed = $this->violations->resolve($violation, $user, trim($data['corrective_action']));

        return redirect()->route('portal.violations.show', $violation)
            ->with($closed ? 'status' : 'error', __($closed ? 'violations.resolved' : 'violations.already_closed'));
    }

    private function viewer(PortalSession $portal): ClientUser
    {
        $user = $portal->user();
        abort_unless($user->hasPermission(ClientPermission::ViolationsReport) || $user->hasPermission(ClientPermission::ViolationsManage), 403);

        return $user;
    }
}
