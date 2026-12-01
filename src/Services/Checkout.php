<?php

namespace Platform\Webshop\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Payment;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Services\Payment\PaymentKeys;
use Platform\Webshop\Services\Payment\PaymentSync;

/**
 * Bestellen und bezahlen in einem Zug: Bestellung annehmen, Zahlung bei
 * Mollie anlegen, Checkout-Link zurückgeben.
 *
 * Ohne Zahlungsanbieter wird gar nicht erst bestellt – es sei denn, das
 * Team hat „Ohne Bezahlung testen“ eingeschaltet (oder die Umgebung erlaubt
 * es, WEBSHOP_WITHOUT_PAYMENT). Dann gilt die Bestellung sofort als
 * bestätigt. Ein gültiger Mollie-Schlüssel geht immer vor.
 */
class Checkout
{
    public function __construct(
        protected OrderPlacer $placer,
        protected PaymentGateway $gateway,
        protected PaymentKeys $keys,
        protected PaymentSync $sync,
    ) {
    }

    /** @return array{order: Order, checkout_url: ?string} */
    public function start(Shop $shop, array $input, ?string $returnUrl = null): array
    {
        $teamId   = (int) $shop->team_id;
        $key      = $this->keys->forTeam($teamId);
        $settings = Setting::forTeam($teamId);
        $ohne     = ! $key && $settings->allowsWithoutPayment();

        if (! $key && ! $ohne) {
            throw new OrderException('Die Bezahlung ist gerade nicht möglich. Bitte versuch es später noch einmal.', 'payment_unavailable');
        }

        $redirect = $ohne ? null : $this->rueckkehr($settings, $returnUrl);
        $order    = $this->placer->place($shop, $input);

        if ($ohne) {
            $order->update(['status' => OrderStatus::Confirmed, 'paid_at' => now()]);
            app(OrderMailer::class)->confirmation($order);

            return ['order' => $order, 'checkout_url' => null];
        }

        try {
            $state = $this->gateway->create($key, [
                'amount_cents' => $order->total_cents,
                'currency'     => 'EUR',
                'description'  => "{$shop->name} – Bestellung {$order->number}",
                'redirect_url' => str_replace('{order}', $order->uuid, $redirect),
                'webhook_url'  => $this->webhookUrl(),
                'metadata'     => ['order_uuid' => $order->uuid, 'order_number' => $order->number],
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Webshop] Zahlung konnte nicht angelegt werden', ['order' => $order->number, 'error' => $e->getMessage()]);

            $order->update(['status' => OrderStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by' => 'payment', 'cancel_reason' => 'payment_create_failed']);
            PaymentSync::codeFreigeben($order);

            throw new OrderException('Die Bezahlung konnte nicht gestartet werden. Bitte versuch es noch einmal.', 'payment_failed');
        }

        Payment::create([
            'order_id'     => $order->id,
            'provider'     => 'mollie',
            'provider_id'  => $state->id,
            'mode'         => $this->keys->modeForTeam($teamId),
            'amount_cents' => $order->total_cents,
            'currency'     => 'EUR',
            'status'       => $state->status,
        ]);

        return ['order' => $order, 'checkout_url' => $state->checkoutUrl];
    }

    /**
     * Wohin Mollie den Kunden zurückschickt. Nur auf das eingetragene
     * Frontend – sonst wäre der Shop ein offener Weiterleiter. "{order}" wird
     * durch die Bestell-UUID ersetzt.
     */
    protected function rueckkehr(Setting $settings, ?string $returnUrl): string
    {
        $frontend = rtrim((string) $settings->frontend_url, '/');

        if ($returnUrl) {
            $host = parse_url($returnUrl, PHP_URL_HOST);
            $ok   = $frontend !== ''
                && in_array(parse_url($returnUrl, PHP_URL_SCHEME), ['https', 'http'], true)
                && $host && $host === parse_url($frontend, PHP_URL_HOST);

            if (! $ok) {
                throw new OrderException('Ungültige Rücksprungadresse.', 'invalid_return_url');
            }

            return $returnUrl;
        }

        if ($frontend === '') {
            throw new OrderException('Die Bezahlung ist gerade nicht möglich. Bitte versuch es später noch einmal.', 'payment_unavailable');
        }

        return $frontend . '/bestellung/{order}';
    }

    protected function webhookUrl(): ?string
    {
        if (! Route::has('webshop.api.payment.webhook')) {
            return null;
        }

        $url  = route('webshop.api.payment.webhook');
        $host = (string) parse_url($url, PHP_URL_HOST);

        // Mollie nimmt keine Webhooks auf lokale Adressen an.
        return in_array($host, ['localhost', '127.0.0.1'], true) || str_ends_with($host, '.test') ? null : $url;
    }
}
