<?php

namespace Platform\Webshop\Tests\Feature;

use Carbon\Carbon;
use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Payment;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Services\Checkout;
use Platform\Webshop\Services\OrderMailer;
use Platform\Webshop\Services\OrderPlacer;
use Platform\Webshop\Services\Payment\PaymentSync;
use Platform\Webshop\Tests\Support\CountingMailer;
use Platform\Webshop\Tests\Support\FakeGateway;
use Platform\Webshop\Tests\Support\HeraShop;
use Platform\Webshop\Tests\TestCase;

/**
 * Etappe 2: Bestellen, bezahlen, bestätigen – so wie ein Aussteller der HERA
 * es tut.
 */
class BestellenTest extends TestCase
{
    use HeraShop;

    private FakeGateway $mollie;

    private CountingMailer $mailer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mollie = new FakeGateway();
        $this->mailer = new CountingMailer();
        $this->app->instance(PaymentGateway::class, $this->mollie);
        $this->app->instance(OrderMailer::class, $this->mailer);

        $this->heraBereit();
    }

    private function bestellen(array $aenderung = []): Order
    {
        return app(OrderPlacer::class)->place($this->shop, $this->eingabe($aenderung));
    }

    private function abgelehnt(string $code, array $aenderung = []): OrderException
    {
        try {
            $this->bestellen($aenderung);
        } catch (OrderException $e) {
            $this->assertSame($code, $e->errorCode, $e->getMessage());

            return $e;
        }

        $this->fail("Bestellung hätte mit {$code} abgelehnt werden müssen.");
    }

    public function test_bestellung_mit_zwei_lieferzeiten_friert_preise_ein_und_rechnet_steuern_je_satz(): void
    {
        $order = $this->bestellen();

        $this->assertSame('WS-2026-00001', $order->number);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(4150, $order->total_cents);
        $this->assertSame('A12', $order->stand_number);
        $this->assertSame('Brautmoden Schmidt', $order->company, 'Firma kommt aus der Standliste, wenn keine angegeben ist');
        $this->assertSame('maria@example.org', $order->email);
        $this->assertFalse($order->needs_invoice);

        $this->assertSame([2950, 1200], $order->deliveries->pluck('subtotal_cents')->all());
        $this->assertSame(['12:00 Uhr', '14:00 Uhr'], $order->deliveries->pluck('label')->all());

        $haehnchen = $order->items->firstWhere('variant_name', 'Hähnchen');
        $this->assertSame(750, $haehnchen->unit_price_cents, 'eigener Sortenpreis');
        $this->assertSame(650, $order->items->firstWhere('variant_name', 'Falafel')->unit_price_cents, 'Sorte ohne Preis erbt');

        $this->assertEquals([
            ['rate' => 7.0, 'gross_cents' => 3250, 'net_cents' => 3037, 'vat_cents' => 213],
            ['rate' => 19.0, 'gross_cents' => 900, 'net_cents' => 756, 'vat_cents' => 144],
        ], $order->tax_totals);

        // Spätere Preisänderung ändert die Bestellung nicht.
        $this->p['wasser']->update(['price_cents' => 999]);
        $this->assertSame(450, $order->fresh()->items()->where('name', 'Wasser')->value('unit_price_cents'));

        $this->assertSame('WS-2026-00002', $this->bestellen()->number, 'fortlaufend');
    }

    public function test_aktionspreis_gilt_vor_grundpreis(): void
    {
        $this->shop->products()->updateExistingPivot($this->p['kaffee']->id, ['price_cents' => 1000]);

        $order = $this->bestellen();

        $this->assertSame(1000, $order->items->firstWhere('name', 'Kaffee')->unit_price_cents);
    }

    public function test_bestellschluss_gilt_bis_einschliesslich_2359(): void
    {
        Carbon::setTestNow('2027-01-25 23:59:40');
        $this->assertSame(OrderStatus::Pending, $this->bestellen()->status);

        Carbon::setTestNow('2027-01-26 00:00:00');
        $this->abgelehnt('deadline_passed');
    }

    public function test_entwurf_und_geschlossene_aktion_nehmen_nichts_an(): void
    {
        $this->shop->update(['status' => 'announced']);
        $this->abgelehnt('shop_closed');
    }

    public function test_ungueltige_und_gesperrte_codes(): void
    {
        $this->abgelehnt('invalid_code', ['code' => 'HERA2026']);
        $this->abgelehnt('invalid_code', ['code' => '']);

        AccessCode::query()->update(['revoked_at' => now()]);
        $this->abgelehnt('code_revoked');
    }

    public function test_einzelcode_ist_nach_einer_bestellung_verbraucht(): void
    {
        AccessCode::create(['shop_id' => $this->shop->id, 'code' => 'XK7P2M9Q', 'max_uses' => 1]);

        $this->bestellen(['code' => 'xk7p2m9q']);
        $this->abgelehnt('code_used_up', ['code' => 'XK7P2M9Q']);
    }

    public function test_sorte_ist_pflicht_wo_es_sorten_gibt(): void
    {
        $this->abgelehnt('variant_required', ['deliveries' => [
            ['slot_id' => $this->slot['12:00']->id, 'items' => [['product_id' => $this->p['wrap']->id, 'quantity' => 1]]],
        ]]);

        $this->abgelehnt('invalid_variant', ['deliveries' => [
            ['slot_id' => $this->slot['12:00']->id, 'items' => [['product_id' => $this->p['wasser']->id, 'variant_id' => $this->sorte['falafel'], 'quantity' => 1]]],
        ]]);
    }

    public function test_nur_das_aktive_sortiment_der_aktion_ist_bestellbar(): void
    {
        $fremd = Product::create(['team_id' => 2, 'name' => 'Fremdes Bier', 'price_cents' => 1, 'tax_rate' => 19, 'is_active' => true]);
        $nichtImSortiment = Product::create(['team_id' => 1, 'name' => 'Sekt', 'price_cents' => 2500, 'tax_rate' => 19, 'is_active' => true]);

        foreach ([$fremd->id, $nichtImSortiment->id] as $id) {
            $this->abgelehnt('invalid_product', ['deliveries' => [
                ['slot_id' => $this->slot['12:00']->id, 'items' => [['product_id' => $id, 'quantity' => 1]]],
            ]]);
        }

        $this->shop->products()->updateExistingPivot($this->p['wasser']->id, ['is_active' => false]);
        $this->abgelehnt('invalid_product');
    }

    public function test_deaktiviertes_produkt_ist_auch_im_sortiment_nicht_bestellbar(): void
    {
        $this->p['kaffee']->update(['is_active' => false]);

        $this->abgelehnt('invalid_product');
    }

    public function test_lieferzeiten_muessen_zur_aktion_gehoeren_und_einmalig_sein(): void
    {
        $andere = Shop::create(['team_id' => 1, 'name' => 'OLIVIA', 'slug' => 'olivia', 'status' => 'open', 'first_day' => '2027-03-01', 'last_day' => '2027-03-01']);
        $fremderSlot = \Platform\Webshop\Models\DeliverySlot::create(['shop_id' => $andere->id, 'date' => '2027-03-01', 'time_from' => '12:00:00', 'is_active' => true]);

        $items = [['product_id' => $this->p['wasser']->id, 'quantity' => 1]];

        $this->abgelehnt('invalid_slot', ['deliveries' => [['slot_id' => $fremderSlot->id, 'items' => $items]]]);
        $this->abgelehnt('duplicate_slot', ['deliveries' => [
            ['slot_id' => $this->slot['12:00']->id, 'items' => $items],
            ['slot_id' => $this->slot['12:00']->id, 'items' => $items],
        ]]);
        $this->abgelehnt('no_delivery', ['deliveries' => []]);
        $this->abgelehnt('empty_delivery', ['deliveries' => [['slot_id' => $this->slot['12:00']->id, 'items' => []]]]);
    }

    public function test_hoechstmenge_zaehlt_ueber_alle_lieferungen(): void
    {
        $this->shop->products()->updateExistingPivot($this->p['kaffee']->id, ['max_quantity' => 3]);
        $kaffee = fn (int $n) => [['product_id' => $this->p['kaffee']->id, 'quantity' => $n]];

        $e = $this->abgelehnt('max_quantity', ['deliveries' => [
            ['slot_id' => $this->slot['12:00']->id, 'items' => $kaffee(2)],
            ['slot_id' => $this->slot['13:00']->id, 'items' => $kaffee(2)],
        ]]);
        $this->assertSame(3, $e->details['max']);
    }

    public function test_stand_aus_der_liste_oder_frei_je_nach_einstellung(): void
    {
        $this->abgelehnt('stand_required', ['stand_id' => null]);

        $frei = $this->bestellen(['stand_id' => null, 'stand_number' => 'Foyer 7', 'company' => 'Ringe & Co']);
        $this->assertSame('Foyer 7', $frei->stand_number);
        $this->assertNull($frei->stand_id);

        $this->shop->update(['stand_mode' => Shop::STAND_LIST]);
        $this->abgelehnt('stand_required', ['stand_id' => null, 'stand_number' => 'Foyer 7']);

        $this->abgelehnt('invalid_stand', ['stand_id' => 999]);
    }

    public function test_volle_lieferzeit_nimmt_keine_weitere_lieferung(): void
    {
        $this->slot['14:00']->update(['capacity' => 1]);

        $erste = $this->bestellen();
        $this->abgelehnt('slot_full');

        // Eine stornierte Bestellung gibt den Platz wieder frei.
        $erste->update(['status' => OrderStatus::Cancelled]);
        $this->assertSame(OrderStatus::Pending, $this->bestellen()->status);
    }

    public function test_ueber_der_rechnungsgrenze_wird_die_bestellung_markiert(): void
    {
        $order = $this->bestellen(['deliveries' => [
            ['slot_id' => $this->slot['12:00']->id, 'items' => [['product_id' => $this->p['kaffee']->id, 'quantity' => 21]]],
        ]]);

        $this->assertSame(25200, $order->total_cents);
        $this->assertTrue($order->needs_invoice);
    }

    public function test_checkout_legt_mollie_zahlung_an_mit_ruecksprung_aufs_frontend(): void
    {
        $r = app(Checkout::class)->start($this->shop, $this->eingabe());

        $this->assertSame('https://mollie.test/checkout/tr_test1', $r['checkout_url']);
        $this->assertSame(4150, $this->mollie->created[0]['amount_cents']);
        $this->assertSame('test_abc', $this->mollie->created[0]['key']);
        $this->assertSame('https://webshop.culinaria-wuppertal.de/bestellung/' . $r['order']->uuid, $this->mollie->created[0]['redirect_url']);
        $this->assertSame('tr_test1', $r['order']->payment->provider_id);
    }

    public function test_fremde_ruecksprungadresse_wird_abgewiesen(): void
    {
        $this->expectExceptionObject(new OrderException('Ungültige Rücksprungadresse.', 'invalid_return_url'));

        app(Checkout::class)->start($this->shop, $this->eingabe(), 'https://boese.example/danke');
    }

    public function test_ohne_mollie_wird_nicht_bestellt(): void
    {
        \Platform\Webshop\Models\Setting::query()->update(['mollie_enabled' => false]);

        try {
            app(Checkout::class)->start($this->shop, $this->eingabe());
            $this->fail('ohne Zahlungsanbieter bestellt');
        } catch (OrderException $e) {
            $this->assertSame('payment_unavailable', $e->errorCode);
        }

        $this->assertSame(0, Order::count(), 'keine verwaiste Bestellung');
    }

    public function test_bezahlt_bestaetigt_genau_einmal_auch_wenn_webhook_und_rueckkehrseite_zusammentreffen(): void
    {
        $order = app(Checkout::class)->start($this->shop, $this->eingabe())['order'];
        $this->mollie->setStatus('tr_test1', 'paid');

        $sync = app(PaymentSync::class);
        $sync->syncById('tr_test1');
        $sync->sync(Payment::first());

        $order->refresh();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame(['WS-2026-00001'], $this->mailer->sent);
        $this->assertSame('no_comms_module', $order->mail_status, 'Ergebnis des Versands steht an der Bestellung');
    }

    public function test_abgebrochene_zahlung_storniert_und_gibt_den_einzelcode_frei(): void
    {
        AccessCode::create(['shop_id' => $this->shop->id, 'code' => 'XK7P2M9Q', 'max_uses' => 1]);

        $order = app(Checkout::class)->start($this->shop, $this->eingabe(['code' => 'XK7P2M9Q']))['order'];
        $this->mollie->setStatus('tr_test1', 'canceled');
        app(PaymentSync::class)->syncById('tr_test1');

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame('payment_canceled', $order->cancel_reason);
        $this->assertSame([], $this->mailer->sent);

        // Der Kunde kann es mit demselben Code noch einmal versuchen.
        $this->assertSame(OrderStatus::Pending, $this->bestellen(['code' => 'XK7P2M9Q'])->status);
    }

    public function test_spaete_zahlungsmeldung_belebt_stornierte_bestellung_nicht(): void
    {
        $order = app(Checkout::class)->start($this->shop, $this->eingabe())['order'];
        $order->update(['status' => OrderStatus::Cancelled]);

        $this->mollie->setStatus('tr_test1', 'paid');
        app(PaymentSync::class)->syncById('tr_test1');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame([], $this->mailer->sent);
    }

    public function test_mollie_nicht_erreichbar_storniert_die_bestellung(): void
    {
        $this->mollie->failOnCreate = true;

        try {
            app(Checkout::class)->start($this->shop, $this->eingabe());
            $this->fail('hätte scheitern müssen');
        } catch (OrderException $e) {
            $this->assertSame('payment_failed', $e->errorCode);
        }

        $this->assertSame(OrderStatus::Cancelled, Order::first()->status);
    }

    public function test_bestellungen_im_werkzeug_nur_im_eigenen_team(): void
    {
        $order = $this->bestellen();

        $liste = $this->ok('webshop.orders.GET', ['shop' => 'hera-2027']);
        $this->assertSame(1, $liste['count']);
        $this->assertSame('WS-2026-00001', $liste['orders'][0]['number']);

        $detail = $this->ok('webshop.order.GET', ['order' => 'WS-2026-00001']);
        $this->assertCount(2, $detail['deliveries']);
        $this->assertSame(41.5, $detail['total']);

        $fremd = $this->tool('webshop.order.GET', ['order' => $order->uuid], teamId: 2);
        $this->assertSame('NOT_FOUND', $fremd->errorCode);
    }

    public function test_einstellungen_geben_schluessel_nie_heraus(): void
    {
        $s = $this->ok('webshop.settings.PUT', ['mollie_live_key' => 'live_geheim', 'invoice_threshold' => '250,00', 'guest_api_enabled' => true]);

        $this->assertTrue($s['mollie_live_key_set']);
        $this->assertStringNotContainsString('live_geheim', json_encode($s));
        $this->assertSame(250.0, $s['invoice_threshold']);
        $this->assertTrue($s['ready_for_orders']);
        $this->assertContains('mail_channel_id', $s['missing']);

        $falsch = $this->tool('webshop.settings.PUT', ['mollie_live_key' => 'test_vertauscht']);
        $this->assertSame('VALIDATION_ERROR', $falsch->errorCode);
    }
}
