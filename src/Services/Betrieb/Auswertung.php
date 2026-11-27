<?php

namespace Platform\Webshop\Services\Betrieb;

use Illuminate\Support\Collection;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\OrderDelivery;
use Platform\Webshop\Models\Shop;

/**
 * Was die Küche und die Ausfahrer brauchen: Produktionsliste (Artikel ×
 * Lieferzeit) und Lieferliste (je Lieferzeit nach Stand).
 *
 * Es zählen nur bezahlte Bestellungen. Lieferzeiten werden über das gruppiert,
 * was in der Bestellung eingefroren ist (Datum, Uhrzeit, Bezeichnung) – nicht
 * über die Slot-ID: Ein gelöschter Slot darf keine Bestellung aus der Liste
 * fallen lassen.
 */
class Auswertung
{
    public static function slotKey(OrderDelivery $d): string
    {
        return $d->date->format('Y-m-d') . '|' . substr((string) $d->time_from, 0, 5) . '|' . $d->label;
    }

    /** @return Collection<int, OrderDelivery> */
    protected static function lieferungen(Shop $shop): Collection
    {
        return OrderDelivery::withoutGlobalScope('team')
            ->where('team_id', $shop->team_id)
            ->whereHas('order', fn ($q) => $q->withoutGlobalScope('team')
                ->where('shop_id', $shop->id)
                ->where('status', OrderStatus::Confirmed->value))
            ->with([
                'order' => fn ($q) => $q->withoutGlobalScope('team'),
                'items' => fn ($q) => $q->withoutGlobalScope('team'),
            ])
            ->orderBy('date')->orderBy('time_from')->orderBy('id')
            ->get();
    }

    /**
     * Lieferzeiten mit Bestellungen, in zeitlicher Reihenfolge.
     *
     * @return list<array{key: string, date: string, time: string, label: string, title: string, orders: int}>
     */
    public static function lieferzeiten(Shop $shop): array
    {
        return self::lieferungen($shop)
            ->groupBy(fn ($d) => self::slotKey($d))
            ->map(function (Collection $gruppe, string $key) use ($shop) {
                $d = $gruppe->first();

                return [
                    'key'    => $key,
                    'date'   => $d->date->format('Y-m-d'),
                    'time'   => substr((string) $d->time_from, 0, 5),
                    'label'  => $d->label,
                    'title'  => ($shop->isMultiDay() ? $d->date->format('d.m.') . ' · ' : '') . $d->label,
                    'orders' => $gruppe->count(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Produktionsliste: je Artikel (und Sorte) die Menge je Lieferzeit.
     *
     * @return array{slots: list<array>, rows: list<array{name: string, size: ?string, per_slot: array<string,int>, total: int}>}
     */
    public static function produktion(Shop $shop): array
    {
        $reihenfolge = $shop->products()->withoutGlobalScope('team')->get()
            ->mapWithKeys(fn ($p) => [$p->id => (int) $p->pivot->sort_order]);

        $zeilen = [];

        foreach (self::lieferungen($shop) as $d) {
            $slot = self::slotKey($d);

            foreach ($d->items as $i) {
                $k = ($i->product_id ?? 'x' . $i->name) . ':' . ($i->variant_id ?? $i->variant_name ?? '-');

                $zeilen[$k] ??= [
                    'name'     => $i->displayName(),
                    'size'     => $i->size_label,
                    'sort'     => $reihenfolge[$i->product_id] ?? PHP_INT_MAX,
                    'per_slot' => [],
                    'total'    => 0,
                ];

                $zeilen[$k]['per_slot'][$slot] = ($zeilen[$k]['per_slot'][$slot] ?? 0) + $i->quantity;
                $zeilen[$k]['total'] += $i->quantity;
            }
        }

        $rows = collect($zeilen)
            ->sortBy([['sort', 'asc'], ['name', 'asc']])
            ->map(fn ($z) => collect($z)->except('sort')->all())
            ->values()
            ->all();

        return ['slots' => self::lieferzeiten($shop), 'rows' => $rows];
    }

    /**
     * Lieferliste: je Lieferzeit die Stopps, nach Standnummer natürlich
     * sortiert (A2 vor A10).
     *
     * @return list<array{slot: array, stops: list<array>}>
     */
    public static function lieferliste(Shop $shop, ?string $nurSlot = null): array
    {
        $slots = collect(self::lieferzeiten($shop))->keyBy('key');

        return self::lieferungen($shop)
            ->groupBy(fn ($d) => self::slotKey($d))
            ->filter(fn ($g, $key) => $nurSlot === null || $key === $nurSlot)
            ->map(fn (Collection $gruppe, string $key) => [
                'slot'  => $slots[$key],
                'stops' => $gruppe
                    ->map(fn (OrderDelivery $d) => self::stopp($d))
                    ->sort(fn ($a, $b) => strnatcasecmp($a['stand'] ?? "\u{FFFF}", $b['stand'] ?? "\u{FFFF}") ?: strcmp($a['number'], $b['number']))
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    protected static function stopp(OrderDelivery $d): array
    {
        /** @var Order $o */
        $o = $d->order;

        return [
            'number'  => $o->number,
            'stand'   => $o->stand_number,
            'company' => $o->company,
            'contact' => $o->contact_name,
            'phone'   => $o->phone,
            'notes'   => $o->notes,
            'items'   => $d->items->map(fn ($i) => [
                'quantity' => $i->quantity,
                'name'     => $i->displayName(),
                'size'     => $i->size_label,
            ])->values()->all(),
        ];
    }
}
