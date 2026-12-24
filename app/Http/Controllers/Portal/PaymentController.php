<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Enums\ClientUserRole;
use App\Enums\PortalBlock;
use App\Http\Controllers\Controller;
use App\Services\PortalSession;
use App\Services\SubscriptionPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The screen an approved company sees until its subscription is paid: the amount, SAFORA's bank
 * transfer details and «أكملت الدفع», which opens the portal at once (no admin approval).
 */
class PaymentController extends Controller
{
    public function show(Request $request, PortalSession $portal, SubscriptionPayments $payments): View|RedirectResponse
    {
        $user = $request->user('client');

        if (($redirect = $this->notUnpaid($user->portalBlock($portal->isImpersonated()))) !== null) {
            return $redirect;
        }

        $subscription = $user->client->subscription->loadMissing('plan', 'client');

        return view('portal.payment', [
            'user' => $user,
            'client' => $user->client,
            'subscription' => $subscription,
            'quote' => $payments->amountDue($subscription),
            'bank' => $payments->bankDetails(),
            'canPay' => $user->role === ClientUserRole::Owner,
        ]);
    }

    public function store(Request $request, PortalSession $portal, SubscriptionPayments $payments): RedirectResponse
    {
        $user = $request->user('client');

        if (($redirect = $this->notUnpaid($user->portalBlock($portal->isImpersonated()))) !== null) {
            return $redirect;
        }

        abort_unless($user->role === ClientUserRole::Owner, 403);

        $data = $request->validate([
            'transfer_number' => ['nullable', 'string', 'max:64'],
        ]);

        $payments->confirmByClient($user->client->subscription, $user, $data['transfer_number'] ?? null);

        return redirect()->route('portal.home')->with('status', __('portal.payment.confirmed'));
    }

    private function notUnpaid(?PortalBlock $block): ?RedirectResponse
    {
        return match ($block) {
            PortalBlock::Unpaid => null,
            null => redirect()->route('portal.home'),
            default => redirect()->route('portal.blocked'),
        };
    }
}
