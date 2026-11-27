<?php

namespace Platform\Webshop\Services\Betrieb;

use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Shop;

/**
 * CSV für Excel: Semikolon, Komma als Dezimaltrenner, UTF-8 mit BOM – so
 * öffnet ein deutsches Excel die Datei per Doppelklick richtig.
 */
class Export
{
    /** Eine Zeile je Position, alle Bestellungen der Aktion (auch offene und stornierte). */
    public static function bestellungen(Shop $shop): string
    {
        $kopf = [
            'Bestellnummer', 'Status', 'Bestellt am', 'Bezahlt am', 'Stand', 'Firma', 'Ansprechpartner', 'E-Mail', 'Telefon',
            'Rechnungsanschrift', 'Rechnung nötig', 'Lieferdatum', 'Lieferzeit', 'Artikel', 'Größe', 'Menge',
            'Einzelpreis', 'Summe', 'MwSt %', 'Bestellsumme', 'Erstattet', 'Anmerkung',
        ];

        $orders = Order::withoutGlobalScope('team')
            ->where('shop_id', $shop->id)
            ->where('team_id', $shop->team_id)
            ->with([
                'deliveries' => fn ($q) => $q->withoutGlobalScope('team')->with(['items' => fn ($i) => $i->withoutGlobalScope('team')]),
                'payment'    => fn ($q) => $q->withoutGlobalScope('team'),
            ])
            ->orderBy('number')
            ->get();

        $zeilen = [];

        foreach ($orders as $o) {
            $anschrift = $o->hasBillingAddress() ? "{$o->billing_street}, {$o->billing_zip} {$o->billing_city}" : '';

            foreach ($o->deliveries as $d) {
                foreach ($d->items as $i) {
                    $zeilen[] = [
                        $o->number, $o->status->label(), $o->created_at?->format('d.m.Y H:i'), $o->paid_at?->format('d.m.Y H:i'),
                        $o->stand_number, $o->company, $o->contact_name, $o->email, $o->phone,
                        $anschrift, $o->needs_invoice ? 'ja' : 'nein', $d->date->format('d.m.Y'), $d->label,
                        $i->displayName(), $i->size_label, $i->quantity,
                        self::euro($i->unit_price_cents), self::euro($i->line_total_cents),
                        self::zahl((float) $i->tax_rate), self::euro($o->total_cents),
                        self::euro((int) ($o->payment?->refunded_cents ?? 0)), $o->notes,
                    ];
                }
            }
        }

        return self::csv($kopf, $zeilen);
    }

    /** Lieferliste als CSV – eine Zeile je Position, gruppiert nach Lieferzeit und Stand. */
    public static function lieferliste(Shop $shop, ?string $slot = null): string
    {
        $kopf   = ['Lieferdatum', 'Lieferzeit', 'Stand', 'Firma', 'Ansprechpartner', 'Telefon', 'Bestellnummer', 'Menge', 'Artikel', 'Größe', 'Anmerkung'];
        $zeilen = [];

        foreach (Auswertung::lieferliste($shop, $slot) as $gruppe) {
            foreach ($gruppe['stops'] as $s) {
                foreach ($s['items'] as $i) {
                    $zeilen[] = [
                        date('d.m.Y', strtotime($gruppe['slot']['date'])), $gruppe['slot']['label'],
                        $s['stand'], $s['company'], $s['contact'], $s['phone'], $s['number'],
                        $i['quantity'], $i['name'], $i['size'], $s['notes'],
                    ];
                }
            }
        }

        return self::csv($kopf, $zeilen);
    }

    /** Produktionsliste: Artikel × Lieferzeit. */
    public static function produktion(Shop $shop): string
    {
        $p    = Auswertung::produktion($shop);
        $kopf = array_merge(['Artikel', 'Größe'], array_column($p['slots'], 'title'), ['Gesamt']);

        $zeilen = array_map(fn ($r) => array_merge(
            [$r['name'], $r['size']],
            array_map(fn ($s) => $r['per_slot'][$s['key']] ?? 0, $p['slots']),
            [$r['total']],
        ), $p['rows']);

        return self::csv($kopf, $zeilen);
    }

    protected static function csv(array $kopf, array $zeilen): string
    {
        $h = fopen('php://temp', 'r+');
        fwrite($h, "\u{FEFF}");
        fputcsv($h, $kopf, ';', '"', '');

        foreach ($zeilen as $z) {
            fputcsv($h, array_map(fn ($v) => self::sicher($v), $z), ';', '"', '');
        }

        rewind($h);
        $out = stream_get_contents($h);
        fclose($h);

        return $out;
    }

    /**
     * Formel-Injektion: Ein Firmenname wie "=HYPERLINK(...)" wird in Excel
     * sonst ausgeführt. Freitext der Kunden landet hier ungefiltert.
     */
    protected static function sicher(mixed $v): mixed
    {
        if (! is_string($v) || $v === '') {
            return $v;
        }

        // "+49 202 …" ist eine Telefonnummer, keine Formel.
        if (preg_match('/^[+-][\d\s()\/.-]+$/', $v)) {
            return $v;
        }

        if (in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $v;
        }

        return $v;
    }

    protected static function euro(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }

    protected static function zahl(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
    }
}
