<?php

namespace Platform\Webshop\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Setting;

/**
 * Mails an den Kunden (du-Form), versendet über den CRM-Comms-Dienst
 * (Postmark) – wie PausePlus, aber mit eigenem Absender in den
 * Webshop-Einstellungen.
 *
 * Das CRM-Modul wird nur über class_exists angefasst: Der Webshop läuft
 * auch ohne. Eine Mail, die nicht rausgeht, wirft nie – das Ergebnis steht
 * an der Bestellung (mail_status), damit das Backoffice es sieht.
 */
class OrderMailer
{
    /** @return string Status: sent | no_comms_module | no_channel | channel_invalid | invalid_recipient | failed */
    public function confirmation(Order $order): string
    {
        $order->loadMissing(['shop', 'deliveries.items']);

        $status = $this->senden(
            $order,
            "Deine Bestellung {$order->number} – {$order->shop->name}",
            'webshop::emails.order-confirmation',
            [
                'beleg'      => Beleg::daten($order),
                'receiptUrl' => self::belegLink($order),
            ],
        );

        $order->forceFill([
            'mail_status'  => $status,
            'mail_sent_at' => $status === 'sent' ? now() : $order->mail_sent_at,
        ])->save();

        return $status;
    }

    /**
     * Storno-Mail. Was zur Erstattung drinsteht, kommt aus der Zahlung, wie sie
     * JETZT ist – erst nach dem Erstattungsversuch aufrufen.
     */
    public function cancellation(Order $order): string
    {
        $order->loadMissing(['shop', 'deliveries']);
        $payment = $order->payment()->withoutGlobalScope('team')->first();

        $bezahlt   = $payment && $payment->status === 'paid' ? $payment->amount_cents : 0;
        $erstattet = $payment ? min($payment->refunded_cents, $bezahlt) : 0;

        $status = $this->senden(
            $order,
            "Storno deiner Bestellung {$order->number} – {$order->shop->name}",
            'webshop::emails.order-cancellation',
            [
                'issuer'    => \Platform\Webshop\Models\Setting::forTeam((int) $order->team_id)->issuer(),
                'erstattet' => $erstattet,
                'offen'     => max(0, $bezahlt - $erstattet),
            ],
        );

        $order->forceFill(['cancel_mail_status' => $status])->save();

        return $status;
    }

    /** Signierter, unbefristeter Link auf den Kaufbeleg. */
    public static function belegLink(Order $order): ?string
    {
        return \Illuminate\Support\Facades\Route::has('webshop.receipt')
            ? URL::signedRoute('webshop.receipt', ['uuid' => $order->uuid])
            : null;
    }

    protected function senden(Order $order, string $betreff, string $ansicht, array $daten): string
    {
        $to = trim((string) $order->email);

        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return 'invalid_recipient';
        }

        if (! class_exists(\Platform\Crm\Models\CommsChannel::class)
            || ! class_exists(\Platform\Crm\Services\Comms\PostmarkEmailService::class)) {
            return 'no_comms_module';
        }

        $channelId = Setting::forTeam((int) $order->team_id)->mail_channel_id;

        if (! $channelId) {
            return 'no_channel';
        }

        $channel = \Platform\Crm\Models\CommsChannel::query()
            ->where('id', $channelId)
            ->where('team_id', (int) $order->team_id)
            ->where('type', 'email')
            ->where('provider', 'postmark')
            ->where('is_active', true)
            ->first();

        if (! $channel) {
            return 'channel_invalid';
        }

        try {
            app(\Platform\Crm\Services\Comms\PostmarkEmailService::class)->send(
                $channel,
                $to,
                $betreff,
                view($ansicht, $daten + ['order' => $order])->render(),
                null,
                [],
                ['context_model' => Order::class, 'context_model_id' => $order->id],
            );

            return 'sent';
        } catch (\Throwable $e) {
            Log::warning('[Webshop] Mail fehlgeschlagen', ['order' => $order->number, 'error' => $e->getMessage()]);

            return 'failed';
        }
    }
}
