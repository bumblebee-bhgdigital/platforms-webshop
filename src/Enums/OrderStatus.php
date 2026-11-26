<?php

namespace Platform\Webshop\Enums;

/**
 * Lebenslauf einer Bestellung.
 *
 * pending   – angelegt, Zahlung läuft
 * confirmed – bezahlt (oder ohne Zahlung bestätigt), wird geliefert
 * cancelled – storniert oder Zahlung gescheitert/abgebrochen/verfallen
 */
enum OrderStatus: string
{
    case Pending   = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending   => 'Zahlung offen',
            self::Confirmed => 'Bestätigt',
            self::Cancelled => 'Storniert',
        };
    }

    /** Zählt für Produktion, Lieferliste und Slot-Kapazität. */
    public function isLive(): bool
    {
        return $this !== self::Cancelled;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
