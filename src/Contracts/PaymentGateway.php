<?php

namespace Platform\Webshop\Contracts;

use Platform\Webshop\Services\Payment\PaymentState;

/**
 * Naht zum Zahlungsanbieter (Mollie).
 *
 * Steht als Schnittstelle da, damit Bestellung, Webhook und Bestätigung ohne
 * echtes Mollie getestet werden können – und damit der Schlüssel später aus
 * platforms-integrations kommen kann, ohne dass sich hier etwas ändert.
 */
interface PaymentGateway
{
    /**
     * Zahlung anlegen.
     *
     * @param  array{amount_cents:int, currency:string, description:string, redirect_url:string, webhook_url:?string, metadata:array}  $payload
     */
    public function create(string $apiKey, array $payload): PaymentState;

    /** Aktuellen Stand einer Zahlung holen. */
    public function fetch(string $apiKey, string $paymentId): PaymentState;

    /**
     * Betrag einer bezahlten Zahlung erstatten. Wirft, wenn der Anbieter ablehnt.
     *
     * @return string ID der Erstattung beim Anbieter
     */
    public function refund(string $apiKey, string $paymentId, int $amountCents, string $currency, string $description): string;
}
