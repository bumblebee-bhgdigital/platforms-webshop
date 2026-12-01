<?php

namespace Platform\Webshop\Enums;

/**
 * Lebenslauf einer Aktion.
 *
 * Bestellbar ist allein OPEN – und auch das nur bis zum Bestellschluss.
 * ANNOUNCED zeigt den Shop schon (z. B. "ab 11.01. bestellbar"), CLOSED zeigt
 * ihn noch, nimmt aber nichts mehr an. DRAFT und ARCHIVED sieht kein Kunde.
 */
enum ShopStatus: string
{
    case Draft     = 'draft';
    case Announced = 'announced';
    case Open      = 'open';
    case Closed    = 'closed';
    case Archived  = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft     => 'Entwurf',
            self::Announced => 'Angekündigt',
            self::Open      => 'Veröffentlicht',
            self::Closed    => 'Geschlossen',
            self::Archived  => 'Archiviert',
        };
    }

    public function isPublic(): bool
    {
        return in_array($this, [self::Announced, self::Open, self::Closed], true);
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $s) => $s->value, self::cases());
    }
}
