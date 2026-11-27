<?php

namespace Platform\Webshop\Tests\Feature;

use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\DeliverySlot;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Payment;
use Platform\Webshop\Models\Refund;
use Platform\Webshop\Services\Betrieb\Auswertung;
use Platform\Webshop\Services\Betrieb\Export;
use Platform\Webshop\Services\Checkout;
use Platform\Webshop\Services\OrderCanceller;
use Platform\Webshop\Services\OrderMailer;
use Platform\Webshop\Services\Payment\PaymentSync;
use Platform\Webshop\Tests\Support\FakeGateway;
use Platform\Webshop\Tests\Support\HeraShop;
use Platform\Webshop\Tests\TestCase;

/**
 * Etappe 4: Storno, Erstattung, Produktions- und Lieferliste, CSV.
 */
class BetriebTest extends TestCase
{
    use HeraShop;

    private FakeGateway $mollie;

    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['view']->addNamespace('webshop', __DIR__ . '/../../resources/views');
        $this->mollie = new FakeGateway();
        $this->app->instance(PaymentGateway::class, $this->mollie);

        $mails = &$this->mails;
        $this->app->instance(OrderMailer::class, new class($mails) extends OrderMailer {
            public function __construct(private array &$log) {}

            public function confirmation(Order $order): string
            {
                $this->log[] = 'bestaetigt:' . $order->number;

                return 'sent';
            }

            public function cancellation(Order $order): string
            {
                $this->log[] = 'storniert:' . $order->number;

                // Die echte Ansicht muss sich rendern lassen.
                $p = $order->payment()->withoutGlobalScope('team')->first();
                view('webshop::emails.order-cancellation', [
                    'order' => $order->load('shop'), 'issuer' => ['name' => 'CULINARIA', 'phone' => null],
                    'erstattet' => $p?->refunded_cents ?? 0, 'offen' => 0,
                ])->render();

                return 'sent';
            }
        });

        $this->heraBereit();
    }

    /** Bestellen und bei Mollie bezahlen. */
    private function bezahlt(array $aenderung = []): Order
    {
        $r = app(Checkout::class)->start($this->shop, $this->eingabe($aenderung));
        $id = $this->mollie->created[array_key_last($this->mollie->created)]['id'];
        $this->mollie->setStatus($id, 'paid');
        app(PaymentSync::class)->syncById($id);

        return $r['order']->fresh();
    }

    public function test_storno_durchs_team_erstattet_den_vollen_betrag_und_schreibt_dem_kunden(): void
    {
        $order = $this->bezahlt();

        $r = app(OrderCanceller::class)->byTeam($order, 'Stand bleibt leer', 7);

        $this->assertSame(['cancelled' => true, 'refund' => 'refunded', 'refund_cents' => 4150, 'mail' => 'sent'], $r);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame('team', $order->fresh()->cancelled_by);
        $this->assertSame(4150, $this->mollie->refunds[0]['amount_cents']);

        $refund = Refund::first();
        $this->assertSame(['refunded', 'triggered', 're_test1', 7], [$refund->status, $refund->source, $refund->provider_refund_id, $refund->created_by]);
        $this->assertSame(4150, Payment::first()->refunded_cents);
        $this->assertNotNull(Payment::first()->refunded_at);
        $this->assertContains('storniert:' . $order->number, $this->mails);
    }

    public function test_doppeltes_storno_erstattet_nicht_doppelt(): void
    {
        $order = $this->bezahlt();
        app(OrderCanceller::class)->byTeam($order);

        try {
            app(OrderCanceller::class)->byTeam($order);
            $this->fail('Zweites Storno hätte abgelehnt werden müssen.');
        } catch (OrderException $e) {
            $this->assertSame('already_cancelled', $e->errorCode);
        }

        $this->assertCount(1, $this->mollie->refunds);
        $this->assertSame('nothing_open', app(OrderCanceller::class)->refundRest($order)['status']);
    }

    public function test_teilweise_schon_erstattet_dann_nur_den_rest(): void
    {
        $order = $this->bezahlt();
        $this->mollie->setReturned('tr_test1', 1000);
        app(PaymentSync::class)->syncById('tr_test1');

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status, 'Teilerstattung storniert nicht');
        $this->assertSame(['external', 1000], [Refund::first()->source, Refund::first()->amount_cents]);

        app(OrderCanceller::class)->byTeam($order);

        $this->assertSame(3150, $this->mollie->refunds[0]['amount_cents']);
        $this->assertSame(4150, Payment::first()->refunded_cents);

        // Der nächste Webhook meldet die eigene Erstattung – keine zweite externe Zeile.
        app(PaymentSync::class)->syncById('tr_test1');
        $this->assertSame(2, Refund::count());
    }

    public function test_gescheiterte_erstattung_storniert_trotzdem_und_laesst_sich_wiederholen(): void
    {
        $order = $this->bezahlt();
        $this->mollie->failOnRefund = true;

        $r = app(OrderCanceller::class)->byTeam($order);

        $this->assertSame('failed', $r['refund']);
        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame('failed', Refund::first()->status);
        $this->assertSame(0, Payment::first()->refunded_cents);

        $this->mollie->failOnRefund = false;
        $this->assertSame('refunded', app(OrderCanceller::class)->refundRest($order)['status']);
        $this->assertSame(4150, Payment::first()->refunded_cents);
    }

    public function test_offene_bestellung_stornieren_ohne_mail_und_zahlung_danach_geht_zurueck(): void
    {
        $order = app(Checkout::class)->start($this->shop, $this->eingabe())['order'];

        $r = app(OrderCanceller::class)->byTeam($order);
        $this->assertSame(['cancelled' => true, 'refund' => 'not_paid', 'refund_cents' => 0, 'mail' => null], $r);

        // Der Kunde hatte den Mollie-Tab noch offen und zahlt doch.
        $this->mollie->setStatus('tr_test1', 'paid');
        app(PaymentSync::class)->syncById('tr_test1');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame(4150, $this->mollie->refunds[0]['amount_cents']);
        $this->assertNotContains('bestaetigt:' . $order->number, $this->mails);
    }

    public function test_volle_erstattung_im_mollie_dashboard_storniert(): void
    {
        $order = $this->bezahlt();
        $this->mollie->setReturned('tr_test1', 0, 4150);
        app(PaymentSync::class)->syncById('tr_test1');

        $order->refresh();
        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame('external', $order->cancelled_by);
        $this->assertStringContainsString('Bank', $order->cancel_reason);
        $this->assertSame('charged_back', Refund::first()->status);
        $this->assertCount(0, $this->mollie->refunds, 'Keine eigene Erstattung obendrauf');
    }

    public function test_storno_gibt_den_einzelcode_frei(): void
    {
        $code  = AccessCode::create(['shop_id' => $this->shop->id, 'code' => 'A12-XY', 'max_uses' => 1]);
        $order = $this->bezahlt(['code' => 'A12-XY']);
        $this->assertSame(1, $code->fresh()->used_count);

        app(OrderCanceller::class)->byTeam($order);

        $this->assertSame(0, $code->fresh()->used_count);
    }

    public function test_kunde_darf_nur_stornieren_wenn_die_aktion_es_erlaubt(): void
    {
        $this->travelTo('2027-01-20 10:00');
        $order = $this->bezahlt();

        try {
            app(OrderCanceller::class)->byCustomer($order);
            $this->fail('HERA erlaubt kein Kunden-Storno.');
        } catch (OrderException $e) {
            $this->assertSame('cancellation_not_allowed', $e->errorCode);
        }

        $this->shop->update(['cancellation_mode' => 'until_deadline']);
        $this->assertTrue(app(OrderCanceller::class)->byCustomer($order->fresh())['cancelled']);
        $this->assertSame('customer', $order->fresh()->cancelled_by);
    }

    public function test_kunden_storno_endet_mit_dem_bestellschluss(): void
    {
        $this->shop->update(['cancellation_mode' => 'until_deadline']);
        $this->travelTo('2027-01-25 23:00');
        $order = $this->bezahlt();

        $this->travelTo('2027-01-26 00:00:30');

        $this->expectException(OrderException::class);
        app(OrderCanceller::class)->byCustomer($order);
    }

    public function test_produktionsliste_zaehlt_nur_bezahltes_je_lieferzeit(): void
    {
        $this->bezahlt();
        $this->bezahlt(['stand_id' => $this->stand['B3'], 'deliveries' => [
            ['slot_id' => $this->slot['14:00']->id, 'items' => [
                ['product_id' => $this->p['wrap']->id, 'variant_id' => $this->sorte['falafel'], 'quantity' => 5],
                ['product_id' => $this->p['kaffee']->id, 'quantity' => 2],
            ]],
        ]]);
        app(Checkout::class)->start($this->shop, $this->eingabe()); // offen – zählt nicht

        $p = Auswertung::produktion($this->shop);

        $this->assertSame(['12:00 Uhr', '14:00 Uhr'], array_column($p['slots'], 'title'));
        [$s12, $s14] = array_column($p['slots'], 'key');

        $zeilen = collect($p['rows'])->keyBy('name');
        $this->assertSame([$s12 => 2, $s14 => 5], $zeilen['Wrap – Falafel']['per_slot']);
        $this->assertSame(7, $zeilen['Wrap – Falafel']['total']);
        $this->assertSame([$s14 => 3], $zeilen['Kaffee']['per_slot']);
        $this->assertSame(['Wrap – Falafel', 'Wrap – Hähnchen', 'Kaffee', 'Wasser'], array_column($p['rows'], 'name'), 'Reihenfolge wie im Sortiment');
    }

    public function test_lieferliste_sortiert_staende_natuerlich_und_ueberlebt_geloeschte_slots(): void
    {
        foreach (['A10', 'A2'] as $nr) {
            $this->bezahlt(['stand_id' => null, 'stand_number' => $nr, 'deliveries' => [
                ['slot_id' => $this->slot['12:00']->id, 'items' => [['product_id' => $this->p['wasser']->id, 'quantity' => 1]]],
            ]]);
        }
        $this->bezahlt(); // A12

        DeliverySlot::whereKey($this->slot['12:00']->id)->delete();

        $liste = Auswertung::lieferliste($this->shop);

        $this->assertSame('12:00 Uhr', $liste[0]['slot']['label']);
        $this->assertSame(['A2', 'A10', 'A12'], array_column($liste[0]['stops'], 'stand'));
        $this->assertSame(['A12'], array_column($liste[1]['stops'], 'stand'));

        $nur = Auswertung::lieferliste($this->shop, $liste[1]['slot']['key']);
        $this->assertCount(1, $nur);
    }

    public function test_csv_ist_excel_tauglich_und_entschaerft_formeln(): void
    {
        $this->bezahlt(['company' => '=HYPERLINK("http://x")', 'phone' => '+49 202 123']);

        $csv = Export::bestellungen($this->shop);

        $this->assertStringStartsWith("\u{FEFF}Bestellnummer;Status;", $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString(';"+49 202 123";', $csv);
        $this->assertStringContainsString(';6,50;13,00;7;41,50;0,00;', $csv);
        $this->assertCount(5, explode("\n", trim($csv)), "Kopf + vier Positionen");

        $this->assertStringContainsString('Wrap – Falafel', Export::produktion($this->shop));
        $this->assertStringContainsString('"12:00 Uhr";A12;', Export::lieferliste($this->shop));
    }

    public function test_werkzeuge_stornieren_und_listen_nur_im_eigenen_team(): void
    {
        $order = $this->bezahlt();

        $this->assertSame('NOT_FOUND', $this->tool('webshop.order.cancel.POST', ['order' => $order->number], teamId: 2)->errorCode);
        $this->assertSame('NOT_FOUND', $this->tool('webshop.production.GET', ['shop' => 'hera-2027'], teamId: 2)->errorCode);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);

        $this->assertSame('NOT_CANCELLED', $this->tool('webshop.order.refund.POST', ['order' => $order->number])->errorCode);

        $p = $this->tool('webshop.production.GET', ['shop' => 'hera-2027']);
        $this->assertTrue($p->success);
        $this->assertCount(4, $p->data['rows']);

        $r = $this->tool('webshop.order.cancel.POST', ['order' => $order->number, 'reason' => 'Doppelt bestellt']);
        $this->assertTrue($r->success);
        $this->assertSame(['refunded', 41.5], [$r->data['refund'], $r->data['refunded']]);

        $this->assertSame('ALREADY_CANCELLED', $this->tool('webshop.order.cancel.POST', ['order' => $order->number])->errorCode);
        $this->assertSame([], $this->tool('webshop.deliveries.GET', ['shop' => 'hera-2027'])->data['deliveries']);

        $get = $this->tool('webshop.order.GET', ['order' => $order->number]);
        $this->assertSame('team', $get->data['cancelled_by']);
        $this->assertSame('refunded', $get->data['refunds'][0]['status']);
    }
}
