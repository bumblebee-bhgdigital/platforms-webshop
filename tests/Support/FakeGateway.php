<?php

namespace Platform\Webshop\Tests\Support;

use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Services\Payment\PaymentState;

/** Mollie ohne Netz: merkt sich Aufrufe, antwortet mit vorgegebenen Ständen. */
class FakeGateway implements PaymentGateway
{
    public array $created = [];

    /** @var array<string, PaymentState> */
    public array $states = [];

    public bool $failOnCreate = false;

    public bool $failOnRefund = false;

    public array $refunds = [];

    public function create(string $apiKey, array $payload): PaymentState
    {
        if ($this->failOnCreate) {
            throw new \RuntimeException('Mollie nicht erreichbar');
        }

        $id = 'tr_test' . (count($this->created) + 1);
        $this->created[] = ['key' => $apiKey, 'id' => $id] + $payload;

        return $this->states[$id] = new PaymentState($id, 'open', "https://mollie.test/checkout/{$id}");
    }

    public function fetch(string $apiKey, string $paymentId): PaymentState
    {
        return $this->states[$paymentId];
    }

    public function refund(string $apiKey, string $paymentId, int $amountCents, string $currency, string $description): string
    {
        if ($this->failOnRefund) {
            throw new \RuntimeException('Mollie lehnt die Erstattung ab');
        }

        $id = 're_test' . (count($this->refunds) + 1);
        $this->refunds[] = ['id' => $id, 'payment' => $paymentId, 'amount_cents' => $amountCents, 'description' => $description];

        $alt = $this->states[$paymentId];
        $this->states[$paymentId] = new PaymentState($alt->id, $alt->status, null, $alt->method, $alt->paidAt, $alt->refundedCents + $amountCents, $alt->chargedBackCents);

        return $id;
    }

    /** Erstattung oder Rückbuchung, die außerhalb des Webshops passiert ist. */
    public function setReturned(string $id, int $refundedCents, int $chargedBackCents = 0): void
    {
        $alt = $this->states[$id];
        $this->states[$id] = new PaymentState($alt->id, $alt->status, null, $alt->method, $alt->paidAt, $refundedCents, $chargedBackCents);
    }

    public function setStatus(string $id, string $status): void
    {
        $this->states[$id] = new PaymentState($id, $status, null, 'creditcard', $status === 'paid' ? now() : null);
    }
}
