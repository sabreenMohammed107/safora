<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Models\Admin;
use App\Models\ClientUser;
use App\Models\Setting;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Paying a subscription after approval. Until a payment gateway exists the client pays by bank
 * transfer and confirms it from the portal (no admin approval needed); an admin can also record a
 * payment by hand. Either way the portal opens at once, the client timeline shows it and the
 * approvers are told.
 */
class SubscriptionPayments
{
    public const string BANK_SETTING = 'bank_transfer';

    /** @var list<string> */
    public const array BANK_FIELDS = ['account_name', 'bank_name', 'iban', 'account_number', 'note'];

    public function __construct(
        private readonly PricingService $pricing,
        private readonly Notifier $notifier,
    ) {}

    /**
     * What the client pays now: the plan, its active branches, the discount and VAT.
     */
    public function amountDue(Subscription $subscription): PriceQuote
    {
        $branches = max(1, $subscription->client->branches()->where('active', true)->count());

        return $this->pricing->quoteSubscription($subscription, $branches);
    }

    /**
     * SAFORA's bank transfer details, as the admin entered them (missing fields are empty strings).
     *
     * @return array{account_name: string, bank_name: string, iban: string, account_number: string, note: string}
     */
    public function bankDetails(): array
    {
        $stored = Setting::read(self::BANK_SETTING);

        return array_combine(self::BANK_FIELDS, array_map(
            fn (string $field): string => trim((string) ($stored[$field] ?? '')),
            self::BANK_FIELDS,
        ));
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function saveBankDetails(array $details): void
    {
        Setting::write(self::BANK_SETTING, array_combine(self::BANK_FIELDS, array_map(
            fn (string $field): string => trim((string) ($details[$field] ?? '')),
            self::BANK_FIELDS,
        )));
    }

    /**
     * The client says the transfer is done: the portal opens and the admins hear about it.
     * Returns false when the subscription was already paid.
     */
    public function confirmByClient(Subscription $subscription, ClientUser $user, ?string $transferNumber = null): bool
    {
        if (! $this->markPaid($subscription, PaymentMethod::BankTransfer, $transferNumber, $user)) {
            return false;
        }

        $this->notifier->clientPaid($subscription->refresh());

        return true;
    }

    /**
     * An admin records a payment received outside the portal (transfer, cash, cheque…).
     */
    public function recordByAdmin(Subscription $subscription, Admin $admin, ?string $reference = null): bool
    {
        if (! $this->markPaid($subscription, PaymentMethod::Manual, $reference, $admin)) {
            return false;
        }

        $this->notifier->paymentRecorded($subscription->refresh());

        return true;
    }

    /**
     * A subscription with nothing to pay (e.g. a 100% discount) is paid on approval.
     */
    public function settleIfFree(Subscription $subscription, ?Model $actor = null): void
    {
        if ($this->amountDue($subscription)->total === 0) {
            $this->markPaid($subscription, PaymentMethod::Manual, null, $actor);
        }
    }

    private function markPaid(Subscription $subscription, PaymentMethod $method, ?string $reference, ?Model $actor): bool
    {
        return DB::transaction(function () use ($subscription, $method, $reference, $actor): bool {
            $locked = Subscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->isPaid()) {
                return false;
            }

            $quote = $this->amountDue($locked);
            $reference = trim((string) $reference);

            $locked->update([
                'paid_at' => now(),
                'payment_method' => $method,
                'paid_amount' => PriceQuote::toDecimal($quote->total),
                'payment_reference' => $reference !== '' ? mb_substr($reference, 0, 64) : null,
            ]);

            $locked->client->logActivity($method === PaymentMethod::BankTransfer ? 'payment_confirmed' : 'payment_recorded', [
                'plan' => $locked->plan->code,
                'cycle' => $locked->cycle->value,
                'amount' => PriceQuote::toDecimal($quote->total).' '.$quote->currency,
                'reference' => $locked->payment_reference,
            ], $actor);

            $subscription->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }
}
