<?php

namespace Platform\Webshop\Support;

use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\DeliverySlot;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Models\Stand;

/**
 * Einheitliche Array-Form der Modelle für Werkzeuge (und später die API).
 * Beträge stehen in Euro daneben, damit niemand Cent im Kopf umrechnet.
 */
final class Darstellung
{
    public static function shop(Shop $shop, bool $details = false): array
    {
        $deadline = $shop->orderDeadline();

        $out = [
            'id'                   => $shop->id,
            'uuid'                 => $shop->uuid,
            'name'                 => $shop->name,
            'slug'                 => $shop->slug,
            'status'               => $shop->status->value,
            'status_label'         => $shop->status->label(),
            'first_day'            => $shop->first_day->toDateString(),
            'last_day'             => $shop->last_day->toDateString(),
            'deadline_mode'        => $shop->deadline_mode,
            'order_deadline'       => $deadline->format('Y-m-d H:i'),
            'deadline_days_before' => $shop->deadline_days_before,
            'deadline_time'        => $shop->deadline_time ? substr($shop->deadline_time, 0, 5) : null,
            'cancellation_mode'    => $shop->cancellation_mode,
            'requires_stand'       => $shop->requires_stand,
            'stand_mode'           => $shop->stand_mode,
            'orderable_now'        => $shop->isOrderable(),
            'order_blocker'        => $shop->orderBlocker(),
        ];

        if ($details) {
            $out['description'] = $shop->description;
            $out['notice']      = $shop->notice;
            $out['slots']       = $shop->slots->map(fn ($s) => self::slot($s))->all();
            $out['products']    = $shop->products->map(fn (Product $p) => [
                'product_id'     => $p->id,
                'name'           => $p->name,
                'price'          => Money::toEuro($p->pivot->price_cents ?? $p->price_cents),
                'price_override' => Money::toEuro($p->pivot->price_cents),
                'max_quantity'   => $p->pivot->max_quantity,
                'sort_order'     => $p->pivot->sort_order,
                'is_active'      => (bool) $p->pivot->is_active,
            ])->all();
            $out['stands_count']       = $shop->stands()->where('is_active', true)->count();
            $out['access_codes_count'] = $shop->accessCodes()->count();
        }

        return $out;
    }

    public static function slot(DeliverySlot $slot): array
    {
        return [
            'id'        => $slot->id,
            'date'      => $slot->date->toDateString(),
            'time_from' => substr((string) $slot->time_from, 0, 5),
            'time_to'   => $slot->time_to ? substr((string) $slot->time_to, 0, 5) : null,
            'label'     => $slot->displayLabel(),
            'capacity'  => $slot->capacity,
            'is_active' => $slot->is_active,
        ];
    }

    public static function product(Product $p): array
    {
        return [
            'id'             => $p->id,
            'uuid'           => $p->uuid,
            'name'           => $p->name,
            'category_id'    => $p->category_id,
            'category'       => $p->category?->name,
            'description'    => $p->description,
            'size_label'     => $p->size_label,
            'sku'            => $p->sku,
            'price'          => Money::toEuro($p->price_cents),
            'tax_rate'       => $p->tax_rate,
            'is_vegetarian'  => $p->is_vegetarian,
            'is_vegan'       => $p->is_vegan,
            'is_active'      => $p->is_active,
            'sort_order'     => $p->sort_order,
            'variants'       => $p->variants->map(fn ($v) => [
                'id'        => $v->id,
                'name'      => $v->name,
                'price'     => Money::toEuro($v->price_cents),
                'is_active' => $v->is_active,
            ])->all(),
            'allergen_codes' => $p->allergens->pluck('code')->sort()->values()->all(),
            'additive_codes' => $p->additives->pluck('code')->sort()->values()->all(),
        ];
    }

    public static function stand(Stand $s): array
    {
        return [
            'id'        => $s->id,
            'number'    => $s->number,
            'company'   => $s->company,
            'area'      => $s->area,
            'is_active' => $s->is_active,
        ];
    }

    public static function accessCode(AccessCode $c): array
    {
        return [
            'id'               => $c->id,
            'code'             => $c->code,
            'label'            => $c->label,
            'shared'           => $c->isShared(),
            'max_uses'         => $c->max_uses,
            'used_count'       => $c->used_count,
            'valid_from'       => $c->valid_from?->format('Y-m-d H:i'),
            'expires_at'       => $c->expires_at?->format('Y-m-d H:i'),
            'revoked_at'       => $c->revoked_at?->format('Y-m-d H:i'),
            'usable_now'       => $c->isUsable(),
            'blocker'          => $c->blocker(),
            'invite_token'     => $c->invite_token,
            'prefill_company'  => $c->prefill_company,
            'prefill_stand_id' => $c->prefill_stand_id,
        ];
    }
}
