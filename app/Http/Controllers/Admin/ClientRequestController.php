<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequestDecisionRequest;
use App\Models\ClientRequest;
use App\Models\Sector;
use App\Services\ProductRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Client requests inbox (Sprint 8, 01_ADMIN.md · الطلبات): product requests from client branches,
 * approved into a product for the requesting branch or rejected with a reason. Needs clients.approve.
 */
class ClientRequestController extends Controller
{
    public function __construct(private readonly ProductRequestService $requests) {}

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(RequestStatus::class)]])['status'] ?? RequestStatus::Pending->value;

        return view('admin.requests.index', [
            'requests' => ClientRequest::query()
                ->products()
                ->where('status', $status)
                ->with(['client:id,code,company,company_en', 'branch:id,name,name_en', 'requester:id,name,name_en', 'reviewer:id,name,name_en', 'product'])
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'status' => RequestStatus::from($status),
            'counts' => ClientRequest::query()->products()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'sectors' => Sector::query()->where('active', true)->get()->sortBy(fn (Sector $sector): string => $sector->name)->values(),
        ]);
    }

    public function approve(ProductRequestDecisionRequest $request, ClientRequest $clientRequest): RedirectResponse
    {
        $product = $this->requests->approve($clientRequest, $request->user('admin'), [
            'name_ar' => trim($request->string('name_ar')->value()),
            'name_en' => trim($request->string('name_en')->value()) ?: null,
            'sector_id' => $request->integer('sector_id'),
            'scope' => $request->string('scope')->value(),
            'note' => trim($request->string('note')->value()) ?: null,
        ]);

        return back()->with('status', __('requests.flash.approved', ['code' => $product->code]));
    }

    public function reject(ProductRequestDecisionRequest $request, ClientRequest $clientRequest): RedirectResponse
    {
        $this->requests->reject($clientRequest, $request->user('admin'), trim($request->string('note')->value()));

        return back()->with('status', __('requests.flash.rejected'));
    }
}
