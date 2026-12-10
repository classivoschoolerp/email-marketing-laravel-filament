<?php

declare(strict_types=1);

namespace App\Services\Sms;

use App\Models\Customer;
use App\Models\CustomerLimit;
use App\Services\Quota\QuotaService;

/**
 * SMS credit balance (spec §2.10 F-2.10-003), built exactly like
 * VerificationCredits (D-73).
 *
 * The balance IS the customer's own `customer_limits` row under the flat key
 * `sms_credits` — flat, not dotted, because dotted LIMIT keys break the §3.5
 * matrix form (D-73). A customer with no row starts from the group/config
 * allotment resolved by QuotaService, and a row is materialised on first
 * consumption. null / -1 = unlimited (D-42).
 *
 * PURCHASE HOOK (F-2.10-003 "credits balance & purchase"): top-ups are a
 * billing concern and the billing module already owns the mechanism —
 * App\Services\Billing\BillingCredits::topUp() increments a customer_limits
 * row for a CreditType and writes the credit_transactions ledger entry. SMS
 * is not yet one of the two CreditType cases (sending, verification), and
 * that enum is billing-owned: adding `CreditType::Sms` plus a price-plan
 * credit-pack row is the ONE change that wires selling SMS credits, and it
 * belongs to the billing work package, not here. Until then this class is
 * the single writer, so a top-up path only has to call add(). Documented in
 * docs/sms.md rather than half-built behind the customer's back.
 */
class SmsCredits
{
    public const LIMIT_KEY = 'sms_credits';

    public function __construct(private readonly QuotaService $quota) {}

    /** Remaining credits; null = unlimited. */
    public function remaining(Customer $customer): ?int
    {
        $own = CustomerLimit::query()
            ->where('customer_id', $customer->id)
            ->where('key', self::LIMIT_KEY)
            ->first();

        $value = $own !== null ? $own->value : $this->quota->limitFor($customer, self::LIMIT_KEY);

        if ($value === null || $value < 0) {
            return null;
        }

        return $value;
    }

    public function hasCredits(Customer $customer, int $needed = 1): bool
    {
        $remaining = $this->remaining($customer);

        return $remaining === null || $remaining >= $needed;
    }

    /**
     * Consume credits; false (and no decrement) when the balance is short.
     * Unlimited customers never materialise a row.
     */
    public function consume(Customer $customer, int $amount = 1): bool
    {
        $remaining = $this->remaining($customer);

        if ($remaining === null) {
            return true;
        }

        if ($amount <= 0) {
            return true;
        }

        if ($remaining < $amount) {
            return false;
        }

        $this->write($customer, $remaining - $amount);

        return true;
    }

    /**
     * Give credits back — used when a send is abandoned AFTER the reservation
     * (no gateway, opted out mid-flight), so a customer is never billed for a
     * message that never left.
     */
    public function refund(Customer $customer, int $amount = 1): void
    {
        $remaining = $this->remaining($customer);

        if ($remaining === null || $amount <= 0) {
            return;
        }

        $this->write($customer, $remaining + $amount);
    }

    /** Purchase / operator grant entry point (see the class docblock). */
    public function add(Customer $customer, int $credits): ?int
    {
        $remaining = $this->remaining($customer);

        if ($remaining === null || $credits <= 0) {
            return $remaining;
        }

        $balance = $remaining + $credits;
        $this->write($customer, $balance);

        return $balance;
    }

    private function write(Customer $customer, int $balance): void
    {
        CustomerLimit::query()->updateOrCreate(
            ['customer_id' => $customer->id, 'key' => self::LIMIT_KEY],
            ['value' => max(0, $balance)],
        );
    }
}
