<?php

namespace Platform\Webshop\Support;

use InvalidArgumentException;

/**
 * Freitext aus der Pflegeoberfläche in die Form, die die Werkzeuge erwarten.
 *
 * Eigene Klasse, damit sich die Regeln ohne Livewire testen lassen – und
 * weil Leute aus Excel kopieren: Tabs, Semikolons, "12.00" statt "12:00".
 */
class Eingabe
{
    /**
     * "12:00, 13.00 1400" → ["12:00", "13:00", "14:00"]
     *
     * @return list<string>
     */
    public static function uhrzeiten(string $text): array
    {
        $zeiten = [];

        foreach (preg_split('/[,;\s]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $z) {
            if (! preg_match('/^([01]?\d|2[0-3])(?:[:.]?([0-5]\d))?$/', $z, $m) || (strlen($z) > 2 && ! isset($m[2]))) {
                throw new InvalidArgumentException("„{$z}“ ist keine Uhrzeit (Format 12:00).");
            }

            $zeiten[] = sprintf('%02d:%02d', (int) $m[1], (int) ($m[2] ?? 0));
        }

        if (! $zeiten) {
            throw new InvalidArgumentException('Bitte mindestens eine Uhrzeit angeben, z. B. 12:00, 13:00.');
        }

        return array_values(array_unique($zeiten));
    }

    /**
     * Eine Zeile je Stand: "Nummer; Firma; Bereich" oder mit Tabs (aus Excel).
     *
     * @return list<array{number: string, company: ?string, area: ?string}>
     */
    public static function staende(string $text): array
    {
        $zeilen = [];

        foreach (preg_split('/\R/', $text) as $zeile) {
            if (trim($zeile) === '') {
                continue;
            }

            $teile = array_map('trim', preg_split('/\t|;/', $zeile));

            $zeilen[] = [
                'number'  => $teile[0] ?? '',
                'company' => ($teile[1] ?? '') !== '' ? $teile[1] : null,
                'area'    => ($teile[2] ?? '') !== '' ? $teile[2] : null,
            ];
        }

        return $zeilen;
    }

    /**
     * Sorten, eine je Zeile: "Falafel", "Hähnchen; 7,50", "Rind; aus".
     *
     * @return list<array{name: string, price?: string, is_active?: bool}>
     */
    public static function sorten(string $text): array
    {
        $sorten = [];

        foreach (preg_split('/\R/', $text) as $zeile) {
            if (trim($zeile) === '') {
                continue;
            }

            $teile = array_map('trim', explode(';', $zeile));
            $sorte = ['name' => $teile[0]];

            foreach (array_slice($teile, 1) as $t) {
                if (mb_strtolower($t) === 'aus') {
                    $sorte['is_active'] = false;
                } elseif ($t !== '') {
                    $sorte['price'] = $t;
                }
            }

            $sorten[] = $sorte;
        }

        return $sorten;
    }
}
