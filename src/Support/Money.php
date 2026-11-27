<?php

namespace Platform\Webshop\Support;

use InvalidArgumentException;

/**
 * Euro-Eingaben ↔ Cent.
 *
 * Eingaben kommen aus Excel-Listen, Formularen und Werkzeugen: 3.5, "3,50",
 * "3,50 €". Gespeichert wird immer in Cent.
 */
final class Money
{
    public static function toCents(int|float|string $euro): int
    {
        if (is_string($euro)) {
            $s = trim(str_replace(['€', ' ', "\u{00A0}"], '', $euro));

            // "1.234,50" → "1234.50"; "3,50" → "3.50"
            if (str_contains($s, ',')) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            }

            if (! is_numeric($s)) {
                throw new InvalidArgumentException("Kein Betrag: {$euro}");
            }

            $euro = (float) $s;
        }

        if ($euro < 0) {
            throw new InvalidArgumentException('Ein Preis kann nicht negativ sein.');
        }

        return (int) round($euro * 100);
    }

    public static function toEuro(?int $cents): ?float
    {
        return $cents === null ? null : round($cents / 100, 2);
    }

    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }

    /** Für Eingabefelder: "3,50" – ohne Tausenderpunkt und Währung, damit es so wieder eingelesen werden kann. */
    public static function input(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, ',', '');
    }
}
