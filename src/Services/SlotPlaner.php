<?php

namespace Platform\Webshop\Services;

use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Platform\Webshop\Models\DeliverySlot;
use Platform\Webshop\Models\Shop;

/**
 * Lieferzeiten anlegen: "12:00, 13:00, 14:00 an allen Aktionstagen" in einem Zug.
 *
 * Vorhandene Zeiten (gleicher Tag, gleiche Uhrzeit) werden übersprungen,
 * nicht doppelt angelegt – so lässt sich derselbe Aufruf gefahrlos wiederholen.
 */
class SlotPlaner
{
    /**
     * @param  list<string>|null  $dates  YYYY-MM-DD; null = alle Aktionstage
     * @param  list<string|array{time_from: string, time_to?: ?string, label?: ?string}>  $times
     * @return array{created: list<DeliverySlot>, skipped: list<string>}
     */
    public function plan(Shop $shop, ?array $dates, array $times, ?int $capacity = null): array
    {
        $dates = $dates ?: $this->aktionstage($shop);

        if ($times === []) {
            throw new InvalidArgumentException('Mindestens eine Uhrzeit angeben.');
        }

        $created = [];
        $skipped = [];
        $sort    = (int) $shop->slots()->max('sort_order');

        foreach ($dates as $date) {
            $tag = Carbon::parse($date)->startOfDay();
            $this->imZeitraum($shop, $tag);

            foreach ($times as $t) {
                $t    = is_string($t) ? ['time_from' => $t] : $t;
                $from = $this->uhrzeit($t['time_from'] ?? '');

                $exists = DeliverySlot::withoutGlobalScope('team')
                    ->where('shop_id', $shop->id)
                    ->whereDate('date', $tag)
                    ->where('time_from', $from)
                    ->exists();

                if ($exists) {
                    $skipped[] = $tag->toDateString() . ' ' . substr($from, 0, 5);
                    continue;
                }

                $created[] = DeliverySlot::create([
                    'shop_id'    => $shop->id,
                    'date'       => $tag->toDateString(),
                    'time_from'  => $from,
                    'time_to'    => isset($t['time_to']) && $t['time_to'] ? $this->uhrzeit($t['time_to']) : null,
                    'label'      => $t['label'] ?? null,
                    'capacity'   => $t['capacity'] ?? $capacity,
                    'sort_order' => ++$sort,
                ]);
            }
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    public function imZeitraum(Shop $shop, Carbon $tag): void
    {
        if ($tag->lt($shop->first_day->copy()->startOfDay()) || $tag->gt($shop->last_day->copy()->startOfDay())) {
            throw new InvalidArgumentException(
                "{$tag->format('d.m.Y')} liegt außerhalb der Aktionstage ({$shop->first_day->format('d.m.Y')}–{$shop->last_day->format('d.m.Y')})."
            );
        }
    }

    /** "12" / "12:00" / "12:00:00" → "12:00:00" */
    public function uhrzeit(string $zeit): string
    {
        $zeit = trim($zeit);

        if (! preg_match('/^(\d{1,2})(?::(\d{2}))?(?::\d{2})?$/', $zeit, $m) || (int) $m[1] > 23 || (int) ($m[2] ?? 0) > 59) {
            throw new InvalidArgumentException("Keine Uhrzeit: \"{$zeit}\" (erwartet z. B. 12:00).");
        }

        return sprintf('%02d:%02d:00', $m[1], $m[2] ?? 0);
    }

    /** @return list<string> */
    private function aktionstage(Shop $shop): array
    {
        $tage = [];

        for ($d = $shop->first_day->copy(); $d->lte($shop->last_day); $d->addDay()) {
            $tage[] = $d->toDateString();
        }

        return $tage;
    }
}
