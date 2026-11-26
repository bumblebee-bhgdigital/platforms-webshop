<?php

namespace Platform\Webshop\Services\Payment;

use Platform\Webshop\Models\Setting;

/**
 * Woher der Mollie-Schlüssel eines Teams kommt: aus den Webshop-
 * Einstellungen, sonst aus der Umgebung (WEBSHOP_MOLLIE_KEY, für Demo und
 * Entwicklung).
 */
class PaymentKeys
{
    /** Schlüssel für neue Zahlungen. */
    public function forTeam(int $teamId, ?string $mode = null): ?string
    {
        $s = Setting::forTeam($teamId);

        if ($s->exists && $s->mollie_enabled) {
            // Eine Zahlung wird mit dem Schlüssel abgefragt, mit dem sie
            // angelegt wurde – auch wenn inzwischen auf live umgestellt ist.
            $key = match ($mode) {
                'live'  => $s->mollie_live_key,
                'test'  => $s->mollie_test_key,
                default => $s->mollieKey(),
            };

            if (filled($key)) {
                return $key;
            }
        }

        $env = config('webshop.mollie.api_key');

        return filled($env) ? $env : null;
    }

    public function modeForTeam(int $teamId): string
    {
        $s = Setting::forTeam($teamId);

        if ($s->exists && $s->mollie_enabled && $s->mollieKey()) {
            return $s->mollie_mode;
        }

        return str_starts_with((string) config('webshop.mollie.api_key'), 'live_') ? 'live' : 'test';
    }
}
