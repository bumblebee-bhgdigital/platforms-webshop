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

    public function setStatus(string $id, string $status): void
    {
        $this->states[$id] = new PaymentState($id, $status, null, 'creditcard', $status === 'paid' ? now() : null);
    }
}
