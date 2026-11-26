<?php

namespace Platform\Webshop\Services\Payment;

use Illuminate\Support\Facades\DB;
use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Payment;
use Platform\Webshop\Services\OrderMailer;

/**
 * Gleicht eine Zahlung mit dem Anbieter ab und zieht die Bestellung nach.
 *
 * Zwei Wege führen hierher und kommen fast gleichzeitig an: der Webhook und
 * die Rückkehrseite, die pollt. PausePlus hat gelernt, was ohne Sperre
 * passiert – zwei Bestätigungsmails. Deshalb: Bestellung sperren, Status
 * prüfen, genau einmal umstellen, Mail erst nach der Transaktion.
 */
class PaymentSync
{
    public function __construct(
        protected PaymentGateway $gateway,
        protected PaymentKeys $keys,
    ) {
    }

    /** Vom Webhook: Zahlung per Anbieter-ID. Unbekannte IDs sind kein Fehler. */
    public function syncById(string $providerId): void
    {
        $payment = Payment::withoutGlobalScope('team')->where('provider_id', $providerId)->first();

        if ($payment) {
            $this->sync($payment);
        }
    }

    public function sync(Payment $payment): void
    {
        $key = $this->keys->forTeam((int) $payment->team_id, $payment->mode);

        if (! $key || ! $payment->provider_id) {
            return;
        }

        $this->apply($payment, $this->gateway->fetch($key, $payment->provider_id));
    }

    /** @return bool ob DIESER Aufruf bestätigt hat */
    public function apply(Payment $payment, PaymentState $state): bool
    {
        $payment->update([
            'status'         => $state->status,
            'method'         => $state->method ?? $payment->method,
            'paid_at'        => $state->paidAt ?? $payment->paid_at,
            // Erstattungen/Rückbuchungen nur festhalten. Was daraus für die
            // Bestellung folgt, entscheidet das Backoffice (Etappe 4).
            'refunded_cents' => max($payment->refunded_cents, $state->refundedCents + $state->chargedBackCents),
        ]);

        if (! $state->isPaid() && ! $state->isFailed()) {
            return false;
        }

        $bestaetigt = DB::transaction(function () use ($payment, $state) {
            $order = Order::withoutGlobalScope('team')->lockForUpdate()->find($payment->order_id);

            if (! $order || $order->status !== OrderStatus::Pending) {
                return false;
            }

            if ($state->isPaid()) {
                $order->update(['status' => OrderStatus::Confirmed, 'paid_at' => $state->paidAt ?? now()]);

                return true;
            }

            $order->update([
                'status'        => OrderStatus::Cancelled,
                'cancelled_at'  => now(),
                'cancel_reason' => 'payment_' . $state->status,
            ]);
            self::codeFreigeben($order);

            return false;
        });

        if ($bestaetigt) {
            app(OrderMailer::class)->confirmation($payment->order()->withoutGlobalScope('team')->first());
        }

        return $bestaetigt;
    }

    /** Eine nie bezahlte Bestellung verbraucht keinen Einzelcode. */
    public static function codeFreigeben(Order $order): void
    {
        if ($order->access_code_id) {
            AccessCode::withoutGlobalScope('team')
                ->whereKey($order->access_code_id)
                ->where('used_count', '>', 0)
                ->decrement('used_count');
        }
    }
}
