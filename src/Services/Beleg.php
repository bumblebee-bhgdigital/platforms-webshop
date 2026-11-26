<?php

namespace Platform\Webshop\Services;

use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Setting;

/**
 * Inhalt des Kaufbelegs – für PDF und Mail derselbe.
 *
 * Bis zur Grenze (Vorgabe 250 € brutto) ist der Beleg eine
 * Kleinbetragsrechnung nach § 33 UStDV: Name und Anschrift des Ausstellers,
 * Ausstellungsdatum, Menge und Bezeichnung, Bruttobetrag je Steuersatz und
 * der Steuersatz. Darüber ist er nur eine Bestellbestätigung – die Rechnung
 * stellt die Buchhaltung des Kunden aus (needs_invoice an der Bestellung).
 */
final class Beleg
{
    public static function daten(Order $order): array
    {
        $order->loadMissing(['shop', 'deliveries.items']);
        $settings = Setting::forTeam((int) $order->team_id);

        $kleinbetrag = ! $order->needs_invoice && $settings->missingIssuerFields() === [];

        return [
            'titel'        => $order->status === OrderStatus::Confirmed
                ? ($kleinbetrag ? 'Kaufbeleg' : 'Bestellbestätigung')
                : 'Bestellübersicht',
            'kleinbetrag'  => $kleinbetrag && $order->status === OrderStatus::Confirmed,
            'rechnung_folgt' => $order->needs_invoice,
            'issuer'       => $settings->issuer(),
            'footer'       => $settings->receipt_footer,
            'datum'        => ($order->paid_at ?? $order->created_at)->format('d.m.Y'),
            'leistung'     => $order->deliveries->map(fn ($d) => $d->date->format('d.m.Y'))->unique()->implode(', '),
            'lieferungen'  => $order->deliveries->map(fn ($d) => [
                'label' => $d->date->format('d.m.Y') . ' · ' . $d->label,
                'items' => $d->items->map(fn ($i) => [
                    'name'       => $i->displayName(),
                    'size'       => $i->size_label,
                    'quantity'   => $i->quantity,
                    'unit_cents' => $i->unit_price_cents,
                    'tax_rate'   => $i->tax_rate,
                    'total'      => $i->line_total_cents,
                ])->all(),
                'subtotal' => $d->subtotal_cents,
            ])->all(),
            'steuern'      => $order->tax_totals ?? [],
            'total'        => $order->total_cents,
        ];
    }
}
