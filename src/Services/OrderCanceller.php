<?php

namespace Platform\Webshop\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Payment;
use Platform\Webshop\Models\Refund;
use Platform\Webshop\Services\Payment\PaymentKeys;
use Platform\Webshop\Services\Payment\PaymentSync;

/**
 * Storno und Erstattung.
 *
 * Was PausePlus gelehrt hat und hier von Anfang an gilt:
 * - Genau einmal: Bestellung sperren, Status prüfen, dann umstellen. Zwei
 *   Klicks im Backoffice stornieren und erstatten nicht doppelt.
 * - Erstattet wird nur der offene Rest, nie die volle Summe – es kann schon
 *   im Mollie-Dashboard teilweise erstattet worden sein.
 * - Jede Erstattung ist eine eigene Zeile (webshop_refunds), auch wenn sie
 *   scheitert. Eine gescheiterte Erstattung wirft das Storno nicht um, sie
 *   steht sichtbar an der Bestellung und lässt sich wiederholen.
 * - Der Kunde erfährt davon, nach der Erstattung, damit die Mail sagt, was
 *   wirklich passiert ist.
 */
class OrderCanceller
{
    public const BY_TEAM     = 'team';
    public const BY_CUSTOMER = 'customer';
    public const BY_EXTERNAL = 'external';

    public function __construct(
        protected PaymentGateway $gateway,
        protected PaymentKeys $keys,
    ) {
    }

    /**
     * Storno durch das Team – offene und bezahlte Bestellungen.
     *
     * @return array{cancelled: bool, refund: string, refund_cents: int, mail: ?string}
     */
    public function byTeam(Order $order, ?string $reason = null, ?int $userId = null, bool $refund = true): array
    {
        return $this->stornieren($order, self::BY_TEAM, $reason, $userId, $refund);
    }

    /**
     * Storno durch den Kunden: nur wenn die Aktion es erlaubt und nur bis zum
     * Bestellschluss, und nur bezahlte Bestellungen.
     */
    public function byCustomer(Order $order): array
    {
        $order->loadMissing('shop');

        if ($order->status === OrderStatus::Cancelled) {
            throw new OrderException('Diese Bestellung ist schon storniert.', 'already_cancelled');
        }

        if ($order->status !== OrderStatus::Confirmed || ! $order->shop->isCancellableByCustomer()) {
            throw new OrderException('Diese Bestellung kannst du nicht mehr selbst stornieren. Melde dich gern bei uns.', 'cancellation_not_allowed');
        }

        return $this->stornieren($order, self::BY_CUSTOMER, null, null, true);
    }

    /**
     * Geld ist von außen zurückgegangen (Mollie-Dashboard, Rückbuchung der
     * Bank) – und zwar vollständig. Storno ohne eigene Erstattung.
     */
    public function byExternalReturn(Order $order, bool $chargeback): array
    {
        return $this->stornieren(
            $order,
            self::BY_EXTERNAL,
            $chargeback ? 'Deine Bank hat die Zahlung zurückgebucht.' : 'Der Betrag wurde dir erstattet.',
            null,
            false,
        );
    }

    /**
     * Erstattung (erneut) anstoßen, z. B. wenn sie beim Storno gescheitert ist
     * oder eine Zahlung erst nach dem Storno einging.
     *
     * @return array{status: string, amount_cents: int, refund: ?Refund}
     */
    public function refundRest(Order $order, ?string $reason = null, ?int $userId = null): array
    {
        $payment = Payment::withoutGlobalScope('team')
            ->where('order_id', $order->id)
            ->whereNotNull('provider_id')
            ->latest('id')
            ->first();

        if (! $payment || $payment->status !== 'paid') {
            return ['status' => 'not_paid', 'amount_cents' => 0, 'refund' => null];
        }

        $key = $this->keys->forTeam((int) $order->team_id, $payment->mode);

        if (! $key) {
            return ['status' => 'no_key', 'amount_cents' => 0, 'refund' => null];
        }

        // Reservieren unter Sperre: Wer zuerst kommt, legt die Zeile an; der
        // zweite sieht sie als "pending" und findet nichts mehr offen.
        $refund = DB::transaction(function () use ($payment, $reason, $userId) {
            $p = Payment::withoutGlobalScope('team')->lockForUpdate()->find($payment->id);

            $unterwegs = Refund::withoutGlobalScope('team')
                ->where('payment_id', $p->id)
                ->where('status', 'pending')
                ->sum('amount_cents');

            $offen = $p->amount_cents - $p->refunded_cents - (int) $unterwegs;

            if ($offen <= 0) {
                return null;
            }

            return Refund::create([
                'order_id'     => $p->order_id,
                'payment_id'   => $p->id,
                'source'       => Refund::SOURCE_TRIGGERED,
                'amount_cents' => $offen,
                'status'       => 'pending',
                'reason'       => $reason,
                'created_by'   => $userId,
            ]);
        });

        if (! $refund) {
            return ['status' => 'nothing_open', 'amount_cents' => 0, 'refund' => null];
        }

        try {
            $id = $this->gateway->refund(
                $key,
                $payment->provider_id,
                $refund->amount_cents,
                $payment->currency ?: 'EUR',
                "Erstattung Bestellung {$order->number}",
            );
        } catch (\Throwable $e) {
            Log::warning('[Webshop] Erstattung fehlgeschlagen', ['order' => $order->number, 'error' => $e->getMessage()]);
            $refund->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            return ['status' => 'failed', 'amount_cents' => $refund->amount_cents, 'refund' => $refund];
        }

        DB::transaction(function () use ($refund, $payment, $id) {
            $refund->update(['status' => 'refunded', 'provider_refund_id' => $id]);

            $p = Payment::withoutGlobalScope('team')->lockForUpdate()->find($payment->id);
            $p->refunded_cents += $refund->amount_cents;

            if ($p->refunded_cents >= $p->amount_cents) {
                $p->refunded_at ??= now();
            }

            $p->save();
        });

        return ['status' => 'refunded', 'amount_cents' => $refund->amount_cents, 'refund' => $refund];
    }

    protected function stornieren(Order $order, string $by, ?string $reason, ?int $userId, bool $refund): array
    {
        $warBezahlt = false;

        $storniert = DB::transaction(function () use ($order, $by, $reason, &$warBezahlt) {
            $o = Order::withoutGlobalScope('team')->lockForUpdate()->find($order->id);

            if (! $o || $o->status === OrderStatus::Cancelled) {
                return false;
            }

            $warBezahlt = $o->status === OrderStatus::Confirmed;

            $o->update([
                'status'        => OrderStatus::Cancelled,
                'cancelled_at'  => now(),
                'cancelled_by'  => $by,
                'cancel_reason' => $reason,
            ]);

            PaymentSync::codeFreigeben($o);

            return true;
        });

        if (! $storniert) {
            if ($by === self::BY_TEAM) {
                throw new OrderException('Diese Bestellung ist schon storniert.', 'already_cancelled');
            }

            return ['cancelled' => false, 'refund' => 'skipped', 'refund_cents' => 0, 'mail' => null];
        }

        $order->refresh();

        $erstattung = $refund
            ? $this->refundRest($order, $reason, $userId)
            : ['status' => 'skipped', 'amount_cents' => 0];

        // Wer nie bezahlt hat, bekommt keine Storno-Mail – er hat ja auch
        // keine Bestätigung bekommen.
        $mail = $warBezahlt
            ? app(OrderMailer::class)->cancellation($order)
            : null;

        return [
            'cancelled'    => true,
            'refund'       => $erstattung['status'],
            'refund_cents' => $erstattung['amount_cents'],
            'mail'         => $mail,
        ];
    }
}
