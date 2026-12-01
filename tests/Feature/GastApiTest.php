<?php

namespace Platform\Webshop\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Tests\Support\FakeGateway;
use Platform\Webshop\Tests\Support\HeraShop;
use Platform\Webshop\Tests\TestCase;

/**
 * Die Gast-API, wie das Frontend sie benutzt: Code eingeben, Sortiment holen,
 * bestellen, nach der Zahlung zurückkommen, Beleg öffnen.
 *
 * Die Routen werden hier ohne Token-Middleware geladen; die hängt der Core an.
 */
class GastApiTest extends TestCase
{
    use HeraShop;

    private FakeGateway $mollie;

    protected function getPackageProviders($app): array
    {
        return [\Barryvdh\DomPDF\ServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('webshop.guest_api.team_id', 1);
    }

    protected function defineRoutes($router): void
    {
        $router->prefix('api/webshop')->group(__DIR__ . '/../../routes/api.php');
        $router->prefix('api/webshop')->group(__DIR__ . '/../../routes/guest-api.php');
        $router->prefix('webshop')->group(__DIR__ . '/../../routes/public.php');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app['view']->addNamespace('webshop', __DIR__ . '/../../resources/views');
        $this->mollie = new FakeGateway();
        $this->app->instance(PaymentGateway::class, $this->mollie);

        $this->heraBereit();
    }

    public function test_ohne_gueltigen_code_gibt_es_kein_sortiment(): void
    {
        $this->getJson('/api/webshop/guest/shops/hera-2027')
            ->assertOk()
            ->assertJsonPath('data.orderable', true)
            ->assertJsonMissingPath('data.products');

        $this->postJson('/api/webshop/guest/shops/hera-2027/unlock', ['code' => 'FALSCH'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_code');
    }

    public function test_code_oeffnet_sortiment_mit_sorten_staenden_und_lieferzeiten(): void
    {
        $r = $this->postJson('/api/webshop/guest/shops/hera-2027/unlock', ['code' => 'hera2027'])->assertOk();

        $this->assertSame(['12:00 Uhr', '13:00 Uhr', '14:00 Uhr'], array_column($r->json('data.slots'), 'label'));
        $this->assertSame(['A12', 'B3'], array_column($r->json('data.stands'), 'number'));

        $wrap = collect($r->json('data.products'))->firstWhere('name', 'Wrap');
        $this->assertEquals([6.5, 7.5], array_column($wrap['variants'], 'price'));
        $this->assertArrayHasKey('image_url', $wrap);
        $this->assertNull($wrap['image_url']);
    }

    public function test_entwurf_ist_fuer_gaeste_unsichtbar(): void
    {
        $this->shop->update(['status' => 'draft']);

        $this->getJson('/api/webshop/guest/shops/hera-2027')->assertNotFound();
        $this->getJson('/api/webshop/guest/shops')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_aktion_eines_fremden_teams_ist_nicht_erreichbar(): void
    {
        $this->shop->forceFill(['team_id' => 2])->save();

        $this->getJson('/api/webshop/guest/shops/hera-2027')->assertNotFound();
    }

    public function test_bestellen_bezahlen_zurueckkommen_beleg_oeffnen(): void
    {
        $eingabe = $this->eingabe(['shop' => 'hera-2027']);

        $this->postJson('/api/webshop/guest/orders', array_replace($eingabe, ['legal_accepted' => false]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('legal_accepted');

        $r = $this->postJson('/api/webshop/guest/orders', $eingabe)
            ->assertCreated()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('total', 41.5)
            ->assertJsonPath('checkout_url', 'https://mollie.test/checkout/tr_test1');

        $uuid = $r->json('order_uuid');

        // Zurück vom Bezahlen, bevor der Webhook da war: noch offen, kein Beleg.
        $this->getJson("/api/webshop/guest/orders/{$uuid}")
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.receipt_url', null);

        // Mollie meldet "bezahlt" – die Rückkehrseite fragt selbst nach.
        $this->mollie->setStatus('tr_test1', 'paid');

        $show = $this->getJson("/api/webshop/guest/orders/{$uuid}")
            ->assertJsonPath('data.status', 'confirmed')
            ->assertJsonPath('data.stand_number', 'A12');
        $this->assertCount(2, $show->json('data.deliveries'));

        $pdf = $this->get($show->json('data.receipt_url'));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Ohne Signatur kein Beleg.
        $this->get("/webshop/beleg/{$uuid}")->assertForbidden();
    }

    public function test_kaufbeleg_ist_kleinbetragsrechnung_bis_zur_grenze(): void
    {
        $order = app(\Platform\Webshop\Services\OrderPlacer::class)->place($this->shop, $this->eingabe());
        $order->update(['status' => 'confirmed', 'paid_at' => now()]);

        $html = view('webshop::pdf.receipt', ['order' => $order, 'beleg' => \Platform\Webshop\Services\Beleg::daten($order)])->render();

        $this->assertStringContainsString('Kaufbeleg', $html);
        $this->assertStringContainsString('Kleinbetragsrechnung gemäß § 33 UStDV', $html);
        $this->assertStringContainsString('Johannisberg 40', $html);
        $this->assertStringContainsString('WS-2026-00001', $html);
        $this->assertStringContainsString('31.01.2027', $html, 'Lieferdatum');

        $order->update(['needs_invoice' => true]);
        $html = view('webshop::pdf.receipt', ['order' => $order, 'beleg' => \Platform\Webshop\Services\Beleg::daten($order->fresh())])->render();

        $this->assertStringContainsString('Bestellbestätigung', $html);
        $this->assertStringContainsString('keine Rechnung', $html);
        $this->assertStringNotContainsString('Kleinbetragsrechnung', $html);
    }

    public function test_bestaetigungsmail_ist_per_du(): void
    {
        $order = app(\Platform\Webshop\Services\OrderPlacer::class)->place($this->shop, $this->eingabe());
        $order->update(['status' => 'confirmed', 'paid_at' => now()]);

        $html = view('webshop::emails.order-confirmation', [
            'order'      => $order->load('shop'),
            'beleg'      => \Platform\Webshop\Services\Beleg::daten($order),
            'receiptUrl' => 'https://example.test/beleg',
        ])->render();

        $this->assertStringContainsString('Danke für deine Bestellung', $html);
        $this->assertStringContainsString('Lieferung 31.01.2027 · 14:00 Uhr', $html);
        $this->assertStringNotContainsString(' Sie ', $html);
        $this->assertStringNotContainsString('Ihre', $html);
    }

    public function test_webhook_bestaetigt(): void
    {
        $r = $this->postJson('/api/webshop/guest/orders', $this->eingabe(['shop' => 'hera-2027']))->assertCreated();
        $this->mollie->setStatus('tr_test1', 'paid');

        $this->post('/api/webshop/payment/webhook', ['id' => 'tr_test1'])->assertOk();
        $this->post('/api/webshop/payment/webhook', ['id' => 'tr_unbekannt'])->assertOk();

        $this->assertSame('confirmed', Order::where('uuid', $r->json('order_uuid'))->first()->status->value);
    }

    public function test_kunden_storno_braucht_schalter_und_passende_email(): void
    {
        $r = $this->postJson('/api/webshop/guest/orders', $this->eingabe(['shop' => 'hera-2027']))->assertCreated();
        $uuid = $r->json('order_uuid');
        $this->mollie->setStatus('tr_test1', 'paid');

        $this->getJson("/api/webshop/guest/orders/{$uuid}")->assertJsonPath('data.cancellable', false);
        $this->postJson("/api/webshop/guest/orders/{$uuid}/cancel", ['email' => 'maria@example.org'])
            ->assertStatus(422)->assertJsonPath('code', 'cancellation_not_allowed');

        $this->shop->update(['cancellation_mode' => 'until_deadline']);
        $this->getJson("/api/webshop/guest/orders/{$uuid}")->assertJsonPath('data.cancellable', true);

        $this->postJson("/api/webshop/guest/orders/{$uuid}/cancel", ['email' => 'jemand@anders.de'])->assertNotFound();

        $this->postJson("/api/webshop/guest/orders/{$uuid}/cancel", ['email' => ' MARIA@example.org '])
            ->assertOk()
            ->assertJsonPath('refund', 'refunded')
            ->assertJsonPath('refunded', 41.5);

        $this->getJson("/api/webshop/guest/orders/{$uuid}")
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.cancellable', false);
    }
}
