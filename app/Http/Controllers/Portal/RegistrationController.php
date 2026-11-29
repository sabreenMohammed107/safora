<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReferralController;
use App\Http\Requests\RegisterClientRequest;
use App\Models\SectorCategory;
use App\Services\ClientRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RegistrationController extends Controller
{
    public function create(Request $request): View
    {
        return view('portal.auth.register', [
            'categories' => SectorCategory::query()->active()->orderBy('code')->get(),
            'referringAgent' => ReferralController::referringAgent($request),
        ]);
    }

    public function store(RegisterClientRequest $request, ClientRegistrationService $registration): RedirectResponse
    {
        $client = $registration->register(
            $request->companyData(),
            $request->string('password')->value(),
            $request->documents(),
            ReferralController::referringAgent($request),
        );

        $request->session()->forget(ReferralController::SESSION_KEY);

        return redirect()
            ->route('portal.login')
            ->with('status', __('portal.register.submitted', ['code' => $client->code]));
    }
}
