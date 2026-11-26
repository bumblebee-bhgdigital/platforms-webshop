<?php

namespace Platform\Webshop\Tools\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Models\Shop;

/**
 * Gemeinsame Regeln für Anlegen und Ändern einer Aktion.
 */
trait PflegtShop
{
    protected function shopProperties(): array
    {
        return [
            'name'                 => ['type' => 'string'],
            'slug'                 => ['type' => 'string', 'description' => 'Kurzname in der Adresse; ohne Angabe aus dem Namen.'],
            'description'          => ['type' => ['string', 'null']],
            'notice'               => ['type' => ['string', 'null'], 'description' => 'Hinweis oben im Shop.'],
            'first_day'            => ['type' => 'string', 'description' => 'Erster Aktionstag, YYYY-MM-DD.'],
            'last_day'             => ['type' => 'string', 'description' => 'Letzter Aktionstag; ohne Angabe = first_day (eintägig).'],
            'order_deadline_at'    => ['type' => ['string', 'null'], 'description' => 'Fester Bestellschluss, z. B. "2027-01-25 23:59". Gilt minutengenau einschließlich.'],
            'deadline_days_before' => ['type' => ['integer', 'null'], 'description' => 'Statt festem Datum: Tage vor dem ersten Aktionstag.'],
            'deadline_time'        => ['type' => ['string', 'null'], 'description' => 'Uhrzeit zu deadline_days_before, Vorgabe 23:59.'],
            'cancellation_mode'    => ['type' => 'string', 'enum' => [Shop::CANCELLATION_NONE, Shop::CANCELLATION_UNTIL_DEADLINE], 'description' => 'Darf der Kunde selbst stornieren? none (Vorgabe) oder until_deadline.'],
            'requires_stand'       => ['type' => 'boolean'],
            'stand_mode'           => ['type' => 'string', 'enum' => [Shop::STAND_LIST, Shop::STAND_FREE, Shop::STAND_LIST_OR_FREE], 'description' => 'list = nur aus Standliste, free = Freitext, list_or_free = Liste mit Ausweg (Vorgabe).'],
        ];
    }

    protected function shopRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'name'                 => "{$req}|string|max:255",
            'slug'                 => 'sometimes|nullable|string|max:100|regex:/^[a-z0-9-]+$/',
            'description'          => 'sometimes|nullable|string',
            'notice'               => 'sometimes|nullable|string',
            'first_day'            => "{$req}|date_format:Y-m-d",
            'last_day'             => 'sometimes|nullable|date_format:Y-m-d',
            'order_deadline_at'    => 'sometimes|nullable|date',
            'deadline_days_before' => 'sometimes|nullable|integer|min:0|max:365',
            'deadline_time'        => 'sometimes|nullable|date_format:H:i',
            'cancellation_mode'    => 'sometimes|in:' . Shop::CANCELLATION_NONE . ',' . Shop::CANCELLATION_UNTIL_DEADLINE,
            'requires_stand'       => 'sometimes|boolean',
            'stand_mode'           => 'sometimes|in:' . Shop::STAND_LIST . ',' . Shop::STAND_FREE . ',' . Shop::STAND_LIST_OR_FREE,
            'status'               => 'sometimes|in:' . implode(',', ShopStatus::values()),
        ];
    }

    /** Eingabe → Attribute, inkl. Fristmodus. */
    protected function shopAttributes(array $data, ?Shop $shop, int $teamId): array
    {
        $attrs = $data;

        if (array_key_exists('order_deadline_at', $data) && $data['order_deadline_at']) {
            $attrs['deadline_mode']        = Shop::DEADLINE_FIXED;
            $attrs['order_deadline_at']    = Carbon::parse($data['order_deadline_at']);
            $attrs['deadline_days_before'] = null;
            $attrs['deadline_time']        = null;
        } elseif (array_key_exists('deadline_days_before', $data) && $data['deadline_days_before'] !== null) {
            $attrs['deadline_mode']     = Shop::DEADLINE_RELATIVE;
            $attrs['order_deadline_at'] = null;
        }

        if (! $shop && empty($attrs['last_day'])) {
            $attrs['last_day'] = $attrs['first_day'];
        }

        if (! $shop || array_key_exists('slug', $data) || array_key_exists('name', $data)) {
            $slug = $data['slug'] ?? ($shop?->slug ?? Str::slug($data['name']));
            $attrs['slug'] = $this->freierSlug($teamId, $slug, $shop);
        }

        return $attrs;
    }

    protected function pruefeZeitraum(Shop $shop): void
    {
        if ($shop->last_day->lt($shop->first_day)) {
            throw new InvalidArgumentException('Der letzte Aktionstag liegt vor dem ersten.');
        }

        if ($shop->orderDeadline()->gt($shop->last_day->copy()->endOfDay())) {
            throw new InvalidArgumentException('Der Bestellschluss liegt nach dem letzten Aktionstag.');
        }

        $ausserhalb = $shop->slots()->get()->filter(
            fn ($s) => $s->date->lt($shop->first_day) || $s->date->gt($shop->last_day)
        );

        if ($ausserhalb->isNotEmpty()) {
            throw new InvalidArgumentException(
                'Es gibt Lieferzeiten außerhalb der neuen Aktionstage (' . $ausserhalb->map(fn ($s) => $s->date->format('d.m.'))->unique()->implode(', ')
                . '). Diese zuerst löschen oder verschieben.'
            );
        }
    }

    private function freierSlug(int $teamId, string $slug, ?Shop $shop): string
    {
        $basis = Str::slug($slug) ?: 'aktion';
        $kandidat = $basis;

        for ($i = 2; $this->slugBelegt($teamId, $kandidat, $shop); $i++) {
            $kandidat = "{$basis}-{$i}";
        }

        return $kandidat;
    }

    private function slugBelegt(int $teamId, string $slug, ?Shop $shop): bool
    {
        return Shop::withoutGlobalScope('team')->where('team_id', $teamId)->where('slug', $slug)
            ->when($shop, fn ($q) => $q->whereKeyNot($shop->id))
            ->exists();
    }
}
