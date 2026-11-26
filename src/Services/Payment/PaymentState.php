<?php

namespace Platform\Webshop\Services\Payment;

use Illuminate\Support\Carbon;

/**
 * Was der Zahlungsanbieter über eine Zahlung sagt – unabhängig vom SDK.
 */
final class PaymentState
{
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly ?string $checkoutUrl = null,
        public readonly ?string $method = null,
        public readonly ?Carbon $paidAt = null,
        public readonly int $refundedCents = 0,
        public readonly int $chargedBackCents = 0,
    ) {
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /** Endgültig gescheitert: Geld kommt nicht mehr. */
    public function isFailed(): bool
    {
        return in_array($this->status, ['failed', 'canceled', 'expired'], true);
    }
}
