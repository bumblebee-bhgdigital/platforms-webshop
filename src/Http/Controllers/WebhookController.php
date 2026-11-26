<?php

namespace Platform\Webshop\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Platform\Webshop\Services\Payment\PaymentSync;

/**
 * Mollie-Webhook (Server zu Server). Mollie schickt nur die Zahlungs-ID;
 * den Status holen wir selbst – dem Aufruf selbst wird nichts geglaubt.
 */
class WebhookController
{
    public function __invoke(Request $request, PaymentSync $sync): Response
    {
        $id = (string) $request->input('id');

        if ($id !== '') {
            try {
                $sync->syncById($id);
            } catch (\Throwable $e) {
                report($e);

                return response('', 500); // Mollie versucht es erneut
            }
        }

        return response('', 200);
    }
}
