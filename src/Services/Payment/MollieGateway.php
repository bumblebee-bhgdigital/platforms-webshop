<?php

namespace Platform\Webshop\Services\Payment;

use Illuminate\Support\Carbon;
use Mollie\Api\MollieApiClient;
use Mollie\Api\Resources\Payment as MolliePayment;
use Platform\Webshop\Contracts\PaymentGateway;

/** Mollie über das offizielle SDK (Hosted Checkout). */
class MollieGateway implements PaymentGateway
{
    public function create(string $apiKey, array $payload): PaymentState
    {
        $data = [
            'amount'      => [
                'currency' => $payload['currency'],
                'value'    => number_format($payload['amount_cents'] / 100, 2, '.', ''),
            ],
            'description' => $payload['description'],
            'redirectUrl' => $payload['redirect_url'],
            'metadata'    => $payload['metadata'],
        ];

        // Mollie lehnt Webhooks auf localhost ab – lokal ohne, sonst mit.
        if ($payload['webhook_url']) {
            $data['webhookUrl'] = $payload['webhook_url'];
        }

        return $this->state($this->client($apiKey)->payments->create($data));
    }

    public function fetch(string $apiKey, string $paymentId): PaymentState
    {
        return $this->state($this->client($apiKey)->payments->get($paymentId));
    }

    public function refund(string $apiKey, string $paymentId, int $amountCents, string $currency, string $description): string
    {
        $payment = $this->client($apiKey)->payments->get($paymentId);

        if (! $payment->canBeRefunded()) {
            throw new \RuntimeException('Mollie: Die Zahlung ist nicht (mehr) erstattbar.');
        }

        return $payment->refund([
            'amount'      => ['currency' => $currency, 'value' => number_format($amountCents / 100, 2, '.', '')],
            'description' => $description,
        ])->id;
    }

    protected function state(MolliePayment $p): PaymentState
    {
        return new PaymentState(
            id: $p->id,
            status: (string) $p->status,
            checkoutUrl: $p->getCheckoutUrl(),
            method: $p->method,
            // Mollie liefert UTC mit Zone. Ohne Umrechnung stünde paid_at eine
            // bis zwei Stunden vor der Bestellung – genau das ist PausePlus passiert.
            paidAt: $p->paidAt ? Carbon::parse($p->paidAt)->setTimezone(config('app.timezone')) : null,
            refundedCents: (int) round(((float) $p->getAmountRefunded()) * 100),
            chargedBackCents: (int) round(((float) $p->getAmountChargedBack()) * 100),
        );
    }

    protected function client(string $apiKey): MollieApiClient
    {
        $client = new MollieApiClient();
        $client->setApiKey($apiKey);

        return $client;
    }
}
