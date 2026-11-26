<?php

namespace Platform\Webshop\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\DeliverySlot;
use Platform\Webshop\Models\NumberSequence;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\OrderDelivery;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Models\Stand;

/**
 * Nimmt eine Bestellung an – oder sagt, warum nicht.
 *
 * Der Server glaubt dem Frontend nichts außer der Auswahl: Preise,
 * Steuersätze, Namen und Lieferzeiten kommen aus der Datenbank und werden in
 * die Bestellung eingefroren. Alles läuft in einer Transaktion; scheitert
 * etwas, gibt es keine halbe Bestellung.
 *
 * Eingabe:
 *   code, stand_id | stand_number, company, contact_name, email, phone, notes,
 *   billing{street,zip,city}, legal_accepted,
 *   deliveries: [{slot_id, items: [{product_id, variant_id?, quantity}]}]
 */
class OrderPlacer
{
    public const MAX_QUANTITY_PER_LINE = 999;

    public function place(Shop $shop, array $input): Order
    {
        if ($blocker = $shop->orderBlocker()) {
            throw new OrderException(
                $blocker === 'deadline_passed'
                    ? 'Der Bestellschluss ist leider vorbei.'
                    : 'Für diese Aktion kann gerade nicht bestellt werden.',
                $blocker === 'deadline_passed' ? 'deadline_passed' : 'shop_closed',
            );
        }

        if (empty($input['legal_accepted'])) {
            throw new OrderException('Bitte bestätige die AGB und die Datenschutzhinweise.', 'legal_not_accepted');
        }

        $code = $this->accessCode($shop, (string) ($input['code'] ?? ''));
        [$stand, $standNumber] = $this->stand($shop, $input, $code);

        $sortiment = $this->sortiment($shop);
        $slots     = $this->slots($shop, $input['deliveries'] ?? []);
        $plan      = $this->plan($input['deliveries'], $slots, $sortiment);

        $total = array_sum(array_column($plan, 'subtotal'));

        if ($total <= 0) {
            throw new OrderException('Deine Bestellung ist leer.', 'empty_order');
        }

        $settings = Setting::forTeam((int) $shop->team_id);

        return DB::transaction(function () use ($shop, $input, $code, $stand, $standNumber, $plan, $total, $settings) {
            $this->kapazitaetPruefen($plan);
            $this->codeEinloesen($code);

            $order = Order::create([
                'shop_id'           => $shop->id,
                'number'            => $this->nummer($shop, $settings),
                'status'            => OrderStatus::Pending,
                'access_code_id'    => $code->id,
                'stand_id'          => $stand?->id,
                'stand_number'      => $standNumber,
                'company'           => $this->text($input['company'] ?? null) ?? $stand?->company ?? $code->prefill_company,
                'contact_name'      => $this->text($input['contact_name'] ?? null),
                'email'             => mb_strtolower(trim((string) $input['email'])),
                'phone'             => $this->text($input['phone'] ?? null),
                'notes'             => $this->text($input['notes'] ?? null),
                'billing_street'    => $this->text($input['billing']['street'] ?? null),
                'billing_zip'       => $this->text($input['billing']['zip'] ?? null),
                'billing_city'      => $this->text($input['billing']['city'] ?? null),
                'total_cents'       => $total,
                'tax_totals'        => $this->steuern($plan),
                'needs_invoice'     => $total > $settings->invoice_threshold_cents,
                'legal_accepted_at' => now(),
            ]);

            foreach ($plan as $lieferung) {
                /** @var DeliverySlot $slot */
                $slot = $lieferung['slot'];

                $delivery = OrderDelivery::create([
                    'order_id'       => $order->id,
                    'slot_id'        => $slot->id,
                    'date'           => $slot->date,
                    'time_from'      => $slot->time_from,
                    'time_to'        => $slot->time_to,
                    'label'          => $slot->displayLabel(),
                    'subtotal_cents' => $lieferung['subtotal'],
                ]);

                foreach ($lieferung['lines'] as $line) {
                    $delivery->items()->create($line + ['order_id' => $order->id]);
                }
            }

            return $order->load('deliveries.items');
        });
    }

    protected function accessCode(Shop $shop, string $eingabe): AccessCode
    {
        $code = trim($eingabe) === '' ? null : AccessCode::findForShop($shop, $eingabe);

        if (! $code) {
            throw new OrderException('Diesen Zugangscode kennen wir nicht.', 'invalid_code');
        }

        if ($blocker = $code->blocker()) {
            throw new OrderException(match ($blocker) {
                'used_up'       => 'Dieser Zugangscode wurde schon verwendet.',
                'not_yet_valid' => 'Dieser Zugangscode gilt noch nicht.',
                default         => 'Dieser Zugangscode gilt nicht mehr.',
            }, 'code_' . $blocker);
        }

        return $code;
    }

    /** @return array{0: ?Stand, 1: ?string} */
    protected function stand(Shop $shop, array $input, AccessCode $code): array
    {
        $standId  = $input['stand_id'] ?? $code->prefill_stand_id;
        $freitext = $this->text($input['stand_number'] ?? null);

        $listeErlaubt = $shop->stand_mode !== Shop::STAND_FREE;
        $freiErlaubt  = $shop->stand_mode !== Shop::STAND_LIST;

        if ($standId && $listeErlaubt) {
            $stand = Stand::withoutGlobalScope('team')
                ->where('shop_id', $shop->id)
                ->where('is_active', true)
                ->whereKey($standId)
                ->first();

            if (! $stand) {
                throw new OrderException('Diesen Stand gibt es in der Liste nicht.', 'invalid_stand');
            }

            return [$stand, $stand->number];
        }

        if ($freitext !== null && $freiErlaubt) {
            return [null, mb_substr($freitext, 0, 50)];
        }

        if ($shop->requires_stand) {
            throw new OrderException(
                $listeErlaubt ? 'Bitte wähle deinen Stand aus.' : 'Bitte gib deine Standnummer an.',
                'stand_required',
            );
        }

        return [null, null];
    }

    /**
     * Was in dieser Aktion bestellbar ist: aktive Produkte im aktiven
     * Sortiment, mit ihren aktiven Sorten.
     *
     * @return Collection<int, Product>
     */
    protected function sortiment(Shop $shop): Collection
    {
        return $shop->products()
            ->withoutGlobalScope('team')
            ->wherePivot('is_active', true)
            ->where('webshop_products.is_active', true)
            ->with(['variants' => fn ($q) => $q->withoutGlobalScope('team')->where('is_active', true)])
            ->get()
            ->keyBy('id');
    }

    /** @return Collection<int, DeliverySlot> */
    protected function slots(Shop $shop, mixed $deliveries): Collection
    {
        if (! is_array($deliveries) || $deliveries === []) {
            throw new OrderException('Bitte wähle mindestens eine Lieferzeit.', 'no_delivery');
        }

        $ids = array_map(fn ($d) => (int) ($d['slot_id'] ?? 0), $deliveries);

        if (count($ids) !== count(array_unique($ids))) {
            throw new OrderException('Jede Lieferzeit darf nur einmal vorkommen.', 'duplicate_slot');
        }

        $slots = DeliverySlot::withoutGlobalScope('team')
            ->where('shop_id', $shop->id)
            ->where('is_active', true)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        if ($slots->count() !== count($ids)) {
            throw new OrderException('Eine der Lieferzeiten ist nicht (mehr) buchbar.', 'invalid_slot');
        }

        return $slots;
    }

    /**
     * Lieferungen mit Positionen, Preisen und Zwischensummen – noch ohne zu
     * speichern.
     *
     * @return list<array{slot: DeliverySlot, subtotal: int, lines: list<array>}>
     */
    protected function plan(array $deliveries, Collection $slots, Collection $sortiment): array
    {
        $plan      = [];
        $jeProdukt = [];

        foreach ($deliveries as $d) {
            $slot  = $slots[(int) $d['slot_id']];
            $items = $d['items'] ?? [];

            if (! is_array($items) || $items === []) {
                throw new OrderException('Für ' . $slot->displayLabel() . ' ist nichts ausgewählt.', 'empty_delivery');
            }

            $lines = [];

            foreach ($items as $item) {
                $menge = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);

                if ($menge === false || $menge < 1 || $menge > self::MAX_QUANTITY_PER_LINE) {
                    throw new OrderException('Die Menge muss zwischen 1 und ' . self::MAX_QUANTITY_PER_LINE . ' liegen.', 'invalid_quantity');
                }

                /** @var Product|null $produkt */
                $produkt = $sortiment->get((int) ($item['product_id'] ?? 0));

                if (! $produkt) {
                    throw new OrderException('Ein Artikel ist nicht (mehr) bestellbar.', 'invalid_product', [
                        'product_id' => $item['product_id'] ?? null,
                    ]);
                }

                $sorte = null;

                if ($produkt->variants->isNotEmpty()) {
                    $sorte = $produkt->variants->firstWhere('id', (int) ($item['variant_id'] ?? 0));

                    if (! $sorte) {
                        throw new OrderException("Bitte wähle eine Sorte für „{$produkt->name}“.", 'variant_required', [
                            'product_id' => $produkt->id,
                        ]);
                    }
                } elseif (! empty($item['variant_id'])) {
                    throw new OrderException("„{$produkt->name}“ hat keine Sorten.", 'invalid_variant', [
                        'product_id' => $produkt->id,
                    ]);
                }

                // Eigener Sortenpreis vor Aktionspreis vor Grundpreis.
                $preis = $sorte?->price_cents ?? $produkt->pivot->price_cents ?? $produkt->price_cents;

                $jeProdukt[$produkt->id] = ($jeProdukt[$produkt->id] ?? 0) + $menge;
                $max = $produkt->pivot->max_quantity;

                if ($max !== null && $jeProdukt[$produkt->id] > $max) {
                    throw new OrderException("Von „{$produkt->name}“ kannst du höchstens {$max} Stück bestellen.", 'max_quantity', [
                        'product_id' => $produkt->id,
                        'max'        => $max,
                    ]);
                }

                $lines[] = [
                    'product_id'       => $produkt->id,
                    'variant_id'       => $sorte?->id,
                    'name'             => $produkt->name,
                    'variant_name'     => $sorte?->name,
                    'size_label'       => $produkt->size_label,
                    'unit_price_cents' => $preis,
                    'tax_rate'         => $produkt->tax_rate,
                    'quantity'         => $menge,
                    'line_total_cents' => $preis * $menge,
                ];
            }

            $plan[] = [
                'slot'     => $slot,
                'subtotal' => array_sum(array_column($lines, 'line_total_cents')),
                'lines'    => $lines,
            ];
        }

        return $plan;
    }

    /**
     * Obergrenze je Lieferzeit (Anzahl Lieferungen). Die Slot-Zeile wird
     * gesperrt, damit zwei gleichzeitige Bestellungen nicht beide den
     * letzten Platz bekommen.
     */
    protected function kapazitaetPruefen(array $plan): void
    {
        foreach ($plan as $lieferung) {
            $slot = DeliverySlot::withoutGlobalScope('team')->lockForUpdate()->find($lieferung['slot']->id);

            if ($slot->capacity === null) {
                continue;
            }

            $belegt = OrderDelivery::withoutGlobalScope('team')
                ->where('slot_id', $slot->id)
                ->whereHas('order', fn ($q) => $q->withoutGlobalScope('team')->where('status', '!=', OrderStatus::Cancelled->value))
                ->count();

            if ($belegt >= $slot->capacity) {
                throw new OrderException('Die Lieferzeit ' . $slot->displayLabel() . ' ist leider ausgebucht.', 'slot_full', [
                    'slot_id' => $slot->id,
                ]);
            }
        }
    }

    /** Einzelcodes zählen mit; die Prüfung wiederholt sich unter Sperre. */
    protected function codeEinloesen(AccessCode $code): void
    {
        $frisch = AccessCode::withoutGlobalScope('team')->lockForUpdate()->find($code->id);

        if ($frisch->blocker() === 'used_up') {
            throw new OrderException('Dieser Zugangscode wurde schon verwendet.', 'code_used_up');
        }

        $frisch->increment('used_count');
    }

    /** WS-2027-00001 – Jahr der Bestellung, fortlaufend je Team und Jahr. */
    protected function nummer(Shop $shop, Setting $settings): string
    {
        $jahr = now()->format('Y');
        $lfd  = NumberSequence::next((int) $shop->team_id, "order-{$jahr}");

        return sprintf('%s-%s-%05d', $settings->order_number_prefix ?: 'WS', $jahr, $lfd);
    }

    /**
     * Steuer je Satz aus den Bruttobeträgen. Die Steuer wird je Satz einmal
     * gerundet, netto ist der Rest – so geht netto + Steuer immer auf.
     *
     * @return list<array{rate: float, gross_cents: int, net_cents: int, vat_cents: int}>
     */
    protected function steuern(array $plan): array
    {
        $brutto = [];

        foreach ($plan as $lieferung) {
            foreach ($lieferung['lines'] as $line) {
                $key          = number_format((float) $line['tax_rate'], 2, '.', '');
                $brutto[$key] = ($brutto[$key] ?? 0) + $line['line_total_cents'];
            }
        }

        ksort($brutto);

        return array_map(function (string $rate, int $gross) {
            $vat = (int) round($gross * (float) $rate / (100 + (float) $rate));

            return ['rate' => (float) $rate, 'gross_cents' => $gross, 'net_cents' => $gross - $vat, 'vat_cents' => $vat];
        }, array_keys($brutto), $brutto);
    }

    protected function text(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : null;

        return $v === '' ? null : $v;
    }
}
