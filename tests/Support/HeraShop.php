<?php

namespace Platform\Webshop\Tests\Support;

use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\DeliverySlot;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Models\Stand;

/**
 * Eine bestellbereite HERA: offen, drei Lieferzeiten, Wraps mit Sorten,
 * Kaffee (7 %) und Wasser (19 %), Sammelcode HERA2027, zwei Stände.
 */
trait HeraShop
{
    protected Shop $shop;

    /** @var array<string, DeliverySlot> */
    protected array $slot = [];

    /** @var array<string, Product> */
    protected array $p = [];

    protected array $sorte = [];

    protected array $stand = [];

    protected function heraBereit(): void
    {
        Setting::create([
            'team_id'         => 1,
            'mollie_enabled'  => true,
            'mollie_mode'     => 'test',
            'mollie_test_key' => 'test_abc',
            'frontend_url'    => 'https://webshop.culinaria-wuppertal.de',
            'issuer'          => ['name' => 'CULINARIA', 'street' => 'Johannisberg 40', 'zip' => '42103', 'city' => 'Wuppertal'],
        ]);

        $this->shop = Shop::create([
            'team_id'           => 1,
            'name'              => 'HERA 2027',
            'slug'              => 'hera-2027',
            'status'            => 'open',
            'first_day'         => '2027-01-31',
            'last_day'          => '2027-01-31',
            'order_deadline_at' => '2027-01-25 23:59:00',
        ]);

        foreach (['12:00', '13:00', '14:00'] as $t) {
            $this->slot[$t] = DeliverySlot::create(['shop_id' => $this->shop->id, 'date' => '2027-01-31', 'time_from' => "{$t}:00", 'is_active' => true]);
        }

        $this->p['wrap']   = Product::create(['team_id' => 1, 'name' => 'Wrap', 'price_cents' => 650, 'tax_rate' => 7, 'is_active' => true]);
        $this->p['kaffee'] = Product::create(['team_id' => 1, 'name' => 'Kaffee', 'size_label' => '1 l Kanne', 'price_cents' => 1200, 'tax_rate' => 7, 'is_active' => true]);
        $this->p['wasser'] = Product::create(['team_id' => 1, 'name' => 'Wasser', 'size_label' => '0,75 l', 'price_cents' => 450, 'tax_rate' => 19, 'is_active' => true]);

        $this->sorte['falafel'] = $this->p['wrap']->variants()->create(['name' => 'Falafel', 'is_active' => true])->id;
        $this->sorte['haehnchen'] = $this->p['wrap']->variants()->create(['name' => 'Hähnchen', 'price_cents' => 750, 'is_active' => true])->id;

        foreach (array_values($this->p) as $i => $prod) {
            $this->shop->products()->attach($prod->id, ['sort_order' => $i, 'is_active' => true]);
        }

        AccessCode::create(['shop_id' => $this->shop->id, 'code' => 'HERA2027']);

        $this->stand['A12'] = Stand::create(['shop_id' => $this->shop->id, 'number' => 'A12', 'company' => 'Brautmoden Schmidt', 'is_active' => true])->id;
        $this->stand['B3']  = Stand::create(['shop_id' => $this->shop->id, 'number' => 'B3', 'company' => 'Foto Klick', 'is_active' => true])->id;
    }

    /** Eine gültige Bestellung; $aenderung überschreibt einzelne Felder. */
    protected function eingabe(array $aenderung = []): array
    {
        return array_replace([
            'code'           => 'hera 2027',
            'stand_id'       => $this->stand['A12'],
            'contact_name'   => 'Maria Schmidt',
            'email'          => 'Maria@Example.org',
            'legal_accepted' => true,
            'deliveries'     => [
                ['slot_id' => $this->slot['12:00']->id, 'items' => [
                    ['product_id' => $this->p['wrap']->id, 'variant_id' => $this->sorte['falafel'], 'quantity' => 2],
                    ['product_id' => $this->p['wrap']->id, 'variant_id' => $this->sorte['haehnchen'], 'quantity' => 1],
                    ['product_id' => $this->p['wasser']->id, 'quantity' => 2],
                ]],
                ['slot_id' => $this->slot['14:00']->id, 'items' => [
                    ['product_id' => $this->p['kaffee']->id, 'quantity' => 1],
                ]],
            ],
        ], $aenderung);
    }
}
