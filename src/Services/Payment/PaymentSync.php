<?php

namespace Platform\Webshop\Services\Payment;

use Illuminate\Support\Facades\DB;
use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Payment;
use Platform\Webshop\Models\Refund;
use Platform\Webshop\Services\OrderCanceller;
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
        $vorher = $payment->refunded_cents;

        $payment->update([
            'status'  => $state->status,
            'method'  => $state->method ?? $payment->method,
            'paid_at' => $state->paidAt ?? $payment->paid_at,
        ]);

        $bestaetigt = false;

        if ($state->isPaid() || $state->isFailed()) {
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
                    'cancelled_by'  => 'payment',
                    'cancel_reason' => 'payment_' . $state->status,
                ]);
                self::codeFreigeben($order);

                return false;
            });
        }

        $order = $payment->order()->withoutGlobalScope('team')->first();

        if ($bestaetigt) {
            app(OrderMailer::class)->confirmation($order);
        }

        $this->rueckfluesse($payment, $order, $state, $vorher);

        // Storniert, aber trotzdem bezahlt (der Kunde hatte den Mollie-Tab noch
        // offen): Das Geld gehört ihm, also gleich zurück.
        if ($state->isPaid() && $order?->status === OrderStatus::Cancelled) {
            app(OrderCanceller::class)->refundRest($order, 'Zahlung nach Storno eingegangen');
        }

        return $bestaetigt;
    }

    /**
     * Geld, das außerhalb des Webshops zurückging – im Mollie-Dashboard
     * erstattet oder von der Bank zurückgebucht.
     *
     * Eigene Erstattungen hat OrderCanceller schon in refunded_cents gezählt;
     * was Mollie darüber hinaus meldet, ist von außen gekommen und wird als
     * eigene Zeile festgehalten. Vollständig zurück → Storno samt Mail.
     * Teilweise → nur festhalten: Welche Position gemeint war, weiß niemand.
     */
    protected function rueckfluesse(Payment $payment, ?Order $order, PaymentState $state, int $vorher): void
    {
        $zurueck = $state->refundedCents + $state->chargedBackCents;
        $neu     = $zurueck - $vorher;

        if ($neu <= 0 || ! $order) {
            return;
        }

        $rueckbuchung = $state->chargedBackCents > 0;
        $voll         = $zurueck >= $payment->amount_cents;

        DB::transaction(function () use ($payment, $order, $zurueck, $rueckbuchung, $voll) {
            $p = Payment::withoutGlobalScope('team')->lockForUpdate()->find($payment->id);

            // Ein paralleler Abgleich war schneller.
            if ($p->refunded_cents >= $zurueck) {
                return;
            }

            Refund::create([
                'order_id'     => $order->id,
                'payment_id'   => $p->id,
                'source'       => Refund::SOURCE_EXTERNAL,
                'amount_cents' => $zurueck - $p->refunded_cents,
                'status'       => $rueckbuchung ? 'charged_back' : 'refunded',
                'reason'       => $rueckbuchung ? 'Rückbuchung der Bank' : 'Erstattung außerhalb des Webshops',
            ]);

            $p->refunded_cents = $zurueck;
            if ($voll) {
                $p->refunded_at ??= now();
            }
            $p->save();
        });

        $payment->refresh();

        if ($voll && $order->fresh()->status === OrderStatus::Confirmed) {
            app(OrderCanceller::class)->byExternalReturn($order, $rueckbuchung);
        }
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
