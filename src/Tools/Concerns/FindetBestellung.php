<?php

namespace Platform\Webshop\Tools\Concerns;

use Platform\Webshop\Models\Order;

trait FindetBestellung
{
    /** Bestellung des Teams per Nummer, uuid oder id – sonst NOT_FOUND. */
    protected function bestellung(int $teamId, mixed $ref): Order
    {
        $ref = (string) $ref;

        return Order::withoutGlobalScope('team')
            ->where('team_id', $teamId)
            ->where(function ($q) use ($ref) {
                $q->where('number', $ref)->orWhere('uuid', $ref);

                if (ctype_digit($ref)) {
                    $q->orWhere('id', (int) $ref);
                }
            })
            ->firstOrFail();
    }
}
