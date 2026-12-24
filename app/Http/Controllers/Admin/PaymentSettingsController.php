<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SubscriptionPayments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * SAFORA's bank transfer details, shown to approved clients on the portal payment screen.
 */
class PaymentSettingsController extends Controller
{
    public function update(Request $request, SubscriptionPayments $payments): RedirectResponse
    {
        $data = $request->validate([
            'account_name' => ['nullable', 'string', 'max:120'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'iban' => ['nullable', 'string', 'max:40'],
            'account_number' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $payments->saveBankDetails($data);

        return redirect()->to(route('admin.plans.index').'#bank-details')
            ->with('status', __('admin.plans.bank.saved'));
    }
}
