<?php

namespace Platform\Webshop\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\Additive;
use Platform\Webshop\Models\Allergen;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Services\Checkout;
use Platform\Webshop\Services\OrderCanceller;
use Platform\Webshop\Services\OrderMailer;
use Platform\Webshop\Services\Payment\PaymentSync;
use Platform\Webshop\Support\Money;

/**
 * Gast-API für das Shop-Frontend (z. B. webshop.culinaria-wuppertal.de).
 *
 * Token-gesichert (api.auth). Das Team kommt aus den Einstellungen
 * („Bestellseite verbinden“, sonst WEBSHOP_GUEST_TEAM_ID), nie aus der Anfrage – eine Instanz bedient genau
 * ein Team. Sortiment, Stände und Lieferzeiten gibt es erst nach gültigem
 * Zugangscode: Die Aktionen sind geschlossen.
 */
class GuestController
{
    protected function teamId(): int
    {
        $teamId = Setting::guestTeamId();

        abort_if(! $teamId, 503, 'Gast-API ist nicht konfiguriert.');

        return $teamId;
    }

    protected function findShop(string $ref): Shop
    {
        $shop = Shop::withoutGlobalScope('team')
            ->where('team_id', $this->teamId())
            ->where(fn ($q) => $q->where('slug', $ref)->orWhere('uuid', $ref))
            ->first();

        abort_unless($shop && $shop->status->isPublic(), 404, 'Aktion nicht gefunden.');

        return $shop;
    }

    /** GET /guest/shops – öffentliche Aktionen, ohne Sortiment. */
    public function shops(): JsonResponse
    {
        $shops = Shop::withoutGlobalScope('team')
            ->where('team_id', $this->teamId())
            ->whereIn('status', [ShopStatus::Announced->value, ShopStatus::Open->value, ShopStatus::Closed->value])
            ->orderBy('first_day')
            ->get();

        return response()->json(['data' => $shops->map(fn (Shop $s) => $this->shopKopf($s))->values()]);
    }

    /** GET /guest/shops/{shop} */
    public function shop(string $ref): JsonResponse
    {
        return response()->json(['data' => $this->shopKopf($this->findShop($ref))]);
    }

    /**
     * POST /guest/shops/{shop}/unlock {code} – prüft den Zugangscode und gibt
     * alles zurück, was zum Bestellen nötig ist.
     */
    public function unlock(Request $request, string $ref): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:64']);
        $shop = $this->findShop($ref);
        $code = AccessCode::findForShop($shop, $data['code']);

        if (! $code || $code->blocker()) {
            return response()->json([
                'message' => match ($code?->blocker()) {
                    'used_up'       => 'Dieser Zugangscode wurde schon verwendet.',
                    'not_yet_valid' => 'Dieser Zugangscode gilt noch nicht.',
                    null            => 'Diesen Zugangscode kennen wir nicht.',
                    default         => 'Dieser Zugangscode gilt nicht mehr.',
                },
                'code' => $code ? 'code_' . $code->blocker() : 'invalid_code',
            ], 422);
        }

        $shop->load([
            'slots' => fn ($q) => $q->withoutGlobalScope('team')->where('is_active', true),
            'stands' => fn ($q) => $q->withoutGlobalScope('team')->where('is_active', true),
        ]);

        $produkte = $shop->products()
            ->withoutGlobalScope('team')
            ->wherePivot('is_active', true)
            ->where('webshop_products.is_active', true)
            ->with([
                'category' => fn ($q) => $q->withoutGlobalScope('team'),
                'variants' => fn ($q) => $q->withoutGlobalScope('team')->where('is_active', true),
                'allergens' => fn ($q) => $q->withoutGlobalScope('team'),
                'additives' => fn ($q) => $q->withoutGlobalScope('team'),
            ])
            ->get();

        // Bilder nur für Artikel, die eins haben – sonst eine leere Abfrage
        // gegen die Dateitabelle des Core.
        $produkte->filter(fn ($p) => $p->image_context_file_id)->load('imageFile.variants');

        return response()->json(['data' => $this->shopKopf($shop) + [
            'description' => $shop->description,
            'notice'      => $shop->notice,
            'slots'       => $shop->slots->map(fn ($s) => [
                'id'        => $s->id,
                'date'      => $s->date->toDateString(),
                'time_from' => substr((string) $s->time_from, 0, 5),
                'time_to'   => $s->time_to ? substr((string) $s->time_to, 0, 5) : null,
                'label'     => $s->displayLabel(),
            ])->values(),
            'stands'      => $shop->stand_mode === Shop::STAND_FREE ? [] : $shop->stands->map(fn ($s) => [
                'id'      => $s->id,
                'number'  => $s->number,
                'company' => $s->company,
                'area'    => $s->area,
            ])->values(),
            'products'    => $produkte->map(fn (Product $p) => $this->produkt($p))->values(),
            'legend'      => [
                'allergens' => Allergen::withoutGlobalScope('team')->where('team_id', $shop->team_id)->orderBy('sort_order')->orderBy('code')->get(['code', 'name']),
                'additives' => Additive::withoutGlobalScope('team')->where('team_id', $shop->team_id)->orderBy('sort_order')->orderBy('code')->get(['code', 'name']),
            ],
            'prefill'     => [
                'company'  => $code->prefill_company,
                'stand_id' => $code->prefill_stand_id,
            ],
        ]]);
    }

    /** POST /guest/orders */
    public function placeOrder(Request $request, Checkout $checkout): JsonResponse
    {
        $data = $request->validate([
            'shop'                        => 'required|string',
            'code'                        => 'required|string|max:64',
            'stand_id'                    => 'nullable|integer',
            'stand_number'                => 'nullable|string|max:50',
            'company'                     => 'nullable|string|max:255',
            'contact_name'                => 'required|string|max:255',
            'email'                       => 'required|email|max:255',
            'phone'                       => 'nullable|string|max:40',
            'notes'                       => 'nullable|string|max:2000',
            'billing'                     => 'nullable|array',
            'billing.street'              => 'nullable|string|max:255',
            'billing.zip'                 => 'nullable|string|max:20',
            'billing.city'                => 'nullable|string|max:255',
            'legal_accepted'              => 'accepted',
            'return_url'                  => 'nullable|url|max:500',
            'deliveries'                  => 'required|array|min:1|max:50',
            'deliveries.*.slot_id'        => 'required|integer',
            'deliveries.*.items'          => 'required|array|min:1|max:100',
            'deliveries.*.items.*.product_id' => 'required|integer',
            'deliveries.*.items.*.variant_id' => 'nullable|integer',
            'deliveries.*.items.*.quantity'   => 'required|integer|min:1',
        ]);

        $shop = $this->findShop($data['shop']);

        try {
            $result = $checkout->start($shop, $data, $data['return_url'] ?? null);
        } catch (OrderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode, 'details' => $e->details], 422);
        }

        return response()->json([
            'order_uuid'   => $result['order']->uuid,
            'number'       => $result['order']->number,
            'status'       => $result['order']->status->value,
            'total'        => Money::toEuro($result['order']->total_cents),
            'checkout_url' => $result['checkout_url'],
        ], 201);
    }

    /**
     * GET /guest/orders/{uuid} – für die Rückkehrseite. Steht die Zahlung noch
     * offen, wird bei Mollie nachgefragt; der Webhook kann später kommen als
     * der Kunde.
     */
    public function order(string $uuid, PaymentSync $sync): JsonResponse
    {
        $order = Order::withoutGlobalScope('team')
            ->where('team_id', $this->teamId())
            ->where('uuid', $uuid)
            ->first();

        abort_unless($order, 404, 'Bestellung nicht gefunden.');

        if ($order->status === OrderStatus::Pending && $order->payment) {
            try {
                $sync->sync($order->payment);
                $order->refresh();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $order->load(['shop', 'deliveries.items']);

        return response()->json(['data' => [
            'order_uuid'   => $order->uuid,
            'number'       => $order->number,
            'status'       => $order->status->value,
            'shop'         => $order->shop->name,
            'stand_number' => $order->stand_number,
            'company'      => $order->company,
            'total'        => Money::toEuro($order->total_cents),
            'receipt_url'  => $order->status === OrderStatus::Confirmed ? OrderMailer::belegLink($order) : null,
            // Darf der Kunde selbst stornieren? Für die HERA nie (Schalter aus).
            'cancellable'  => $order->status === OrderStatus::Confirmed && $order->shop->isCancellableByCustomer(),
            'deliveries'   => $order->deliveries->map(fn ($d) => [
                'date'  => $d->date->toDateString(),
                'label' => $d->label,
                'items' => $d->items->map(fn ($i) => [
                    'name'     => $i->displayName(),
                    'quantity' => $i->quantity,
                    'total'    => Money::toEuro($i->line_total_cents),
                ])->values(),
            ])->values(),
        ]]);
    }

    /**
     * Storno durch den Kunden. Die uuid allein reicht nicht – sie steht in der
     * Rücksprung-URL und damit im Browserverlauf. Die E-Mail-Adresse der
     * Bestellung muss dazu passen.
     */
    public function cancelOrder(Request $request, string $uuid, OrderCanceller $canceller): JsonResponse
    {
        $data = $request->validate(['email' => 'required|string|max:255']);

        $order = Order::withoutGlobalScope('team')
            ->where('team_id', $this->teamId())
            ->where('uuid', $uuid)
            ->first();

        if (! $order || ! hash_equals(mb_strtolower(trim($order->email)), mb_strtolower(trim($data['email'])))) {
            return response()->json(['message' => 'Bestellung nicht gefunden.', 'code' => 'not_found'], 404);
        }

        try {
            $r = $canceller->byCustomer($order);
        } catch (OrderException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->errorCode], 422);
        }

        return response()->json([
            'status'   => 'cancelled',
            'refund'   => $r['refund'],
            'refunded' => Money::toEuro($r['refund_cents']),
        ]);
    }

    protected function shopKopf(Shop $s): array
    {
        return [
            'uuid'           => $s->uuid,
            'slug'           => $s->slug,
            'name'           => $s->name,
            'status'         => $s->status->value,
            'first_day'      => $s->first_day->toDateString(),
            'last_day'       => $s->last_day->toDateString(),
            'order_deadline' => $s->orderDeadline()->toIso8601String(),
            'orderable'      => $s->isOrderable(),
            'blocker'        => $s->orderBlocker(),
            'requires_stand' => $s->requires_stand,
            'stand_mode'     => $s->stand_mode,
        ];
    }

    protected function produkt(Product $p): array
    {
        $grund = $p->pivot->price_cents ?? $p->price_cents;

        return [
            'id'           => $p->id,
            'name'         => $p->name,
            'description'  => $p->description,
            'size_label'   => $p->size_label,
            'image_url'    => $p->image_context_file_id ? $p->imageUrl('medium_1_1') : null,
            'category'     => $p->category?->name,
            'price'        => Money::toEuro($grund),
            'tax_rate'     => $p->tax_rate,
            'max_quantity' => $p->pivot->max_quantity,
            'vegetarian'   => $p->is_vegetarian,
            'vegan'        => $p->is_vegan,
            'allergens'    => $p->allergens->pluck('code')->sort()->values(),
            'additives'    => $p->additives->pluck('code')->sort()->values(),
            'variants'     => $p->variants->map(fn ($v) => [
                'id'    => $v->id,
                'name'  => $v->name,
                'price' => Money::toEuro($v->price_cents ?? $grund),
            ])->values(),
        ];
    }
}
