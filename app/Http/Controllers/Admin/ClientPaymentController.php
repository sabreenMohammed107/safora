<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Services\SubscriptionPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * An admin records a payment received outside the portal; the client's portal opens at once.
 */
class ClientPaymentController extends Controller
{
    public function store(Request $request, Client $client, SubscriptionPayments $payments): RedirectResponse
    {
        $data = $request->validate([
            'payment_reference' => ['nullable', 'string', 'max:64'],
        ]);

        $subscription = $client->subscription;

        if ($subscription === null) {
            return back()->with('error', __('admin.clients.no_subscription'));
        }

        $recorded = $payments->recordByAdmin($subscription, $request->user('admin'), $data['payment_reference'] ?? null);

        return redirect()->route('admin.clients.show', $client)
            ->with('status', __($recorded ? 'admin.clients.payment.recorded' : 'admin.clients.payment.already_paid'));
    }
}
