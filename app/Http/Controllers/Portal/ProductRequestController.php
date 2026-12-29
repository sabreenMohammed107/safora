<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\RequiresBranch;
use App\Http\Requests\Portal\ProductRequestRequest;
use App\Models\ClientRequest;
use App\Services\PortalSession;
use App\Services\ProductRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Product requests (Sprint 8): the open branch asks for a product that is not listed; the request is
 * recorded under that branch and reviewed by SAFORA. Members see their branch's requests, the owner
 * every branch's.
 */
class ProductRequestController extends Controller
{
    use RequiresBranch;

    public function __construct(
        private readonly PortalSession $portal,
        private readonly ProductRequestService $requests,
    ) {}

    public function index(): View
    {
        $user = $this->portal->user();

        return view('portal.product-requests.index', [
            'requests' => ClientRequest::query()
                ->products()
                ->where('client_id', $user->client_id)
                ->whereIn('branch_id', $this->portal->currentBranch() ? [$this->portal->currentBranch()->id] : $this->portal->branches()->pluck('id'))
                ->with(['branch:id,name,name_en', 'requester:id,name,name_en', 'product'])
                ->latest()
                ->paginate(20),
            'sectors' => $user->client->allowedSectors()->get()->sortBy(fn ($sector): string => $sector->name)->values(),
            'branch' => $this->portal->currentBranch(),
        ]);
    }

    public function store(ProductRequestRequest $request): RedirectResponse
    {
        $branch = $this->requireBranch($this->portal);

        $this->requests->submit($this->portal->user(), $branch, $request->payload());

        return redirect()->route('portal.product-requests.index')->with('status', __('requests.flash.submitted'));
    }
}
