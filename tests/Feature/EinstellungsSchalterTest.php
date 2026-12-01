<?php

namespace Platform\Webshop\Tests\Feature;

use Platform\Webshop\Contracts\PaymentGateway;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Tests\Support\FakeGateway;
use Platform\Webshop\Tests\Support\HeraShop;
use Platform\Webshop\Tests\TestCase;

/**
 * Bestellseite verbinden und ohne Bezahlung testen – beides in den
 * Einstellungen statt in der .env.
 */
class EinstellungsSchalterTest extends TestCase
{
    use HeraShop;

    private FakeGateway $mollie;

    protected function getPackageProviders($app): array
    {
        return [\Barryvdh\DomPDF\ServiceProvider::class];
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

    public function test_bestellseite_wird_in_den_einstellungen_verbunden(): void
    {
        $this->getJson('/api/webshop/guest/shops')->assertStatus(503);
        $this->assertContains('guest_api', $this->ok('webshop.settings.GET')['missing']);

        $s = $this->ok('webshop.settings.PUT', ['guest_api_enabled' => true]);
        $this->assertTrue($s['guest_api_active']);
        $this->assertNotContains('guest_api', $s['missing']);

        $this->getJson('/api/webshop/guest/shops')->assertOk()->assertJsonPath('data.0.slug', 'hera-2027');
    }

    public function test_nur_ein_team_kann_die_bestellseite_haben(): void
    {
        $this->ok('webshop.settings.PUT', ['guest_api_enabled' => true]);

        $zweites = $this->tool('webshop.settings.PUT', ['guest_api_enabled' => true], teamId: 2);
        $this->assertSame('VALIDATION_ERROR', $zweites->errorCode);
        $this->assertSame(1, Setting::guestTeamId());
    }

    public function test_env_geht_vor(): void
    {
        config(['webshop.guest_api.team_id' => 2]);
        $this->ok('webshop.settings.PUT', ['guest_api_enabled' => true]);

        $s = $this->ok('webshop.settings.GET');
        $this->assertTrue($s['guest_api_from_env']);
        $this->assertFalse($s['guest_api_active']);
        $this->assertSame(2, Setting::guestTeamId());
    }

    public function test_ohne_bezahlung_testen_bestaetigt_sofort(): void
    {
        $this->ok('webshop.settings.PUT', ['guest_api_enabled' => true, 'mollie_enabled' => false]);

        $this->postJson('/api/webshop/guest/orders', $this->eingabe(['shop' => 'hera-2027']))
            ->assertStatus(422)
            ->assertJsonPath('code', 'payment_unavailable');

        $s = $this->ok('webshop.settings.PUT', ['without_payment' => true]);
        $this->assertTrue($s['without_payment_active']);
        $this->assertNotContains('mollie', $s['missing']);

        $this->postJson('/api/webshop/guest/orders', $this->eingabe(['shop' => 'hera-2027']))
            ->assertCreated()
            ->assertJsonPath('checkout_url', null);

        $this->assertSame('confirmed', Order::first()->status->value);
        $this->assertSame([], $this->mollie->created);
    }

    public function test_mollie_geht_vor_wenn_beides_an_ist(): void
    {
        $this->ok('webshop.settings.PUT', ['guest_api_enabled' => true, 'without_payment' => true]);

        $s = $this->ok('webshop.settings.GET');
        $this->assertFalse($s['without_payment_active']);

        $this->postJson('/api/webshop/guest/orders', $this->eingabe(['shop' => 'hera-2027']))
            ->assertCreated()
            ->assertJsonPath('status', 'pending');
    }

    public function test_belegangaben_werden_zusammengefuehrt(): void
    {
        $s = $this->ok('webshop.settings.PUT', ['issuer' => ['phone' => '0202 123']]);

        $this->assertSame('CULINARIA', $s['issuer']['name']);
        $this->assertSame('0202 123', $s['issuer']['phone']);

        $s = $this->ok('webshop.settings.PUT', ['issuer' => ['phone' => null]]);
        $this->assertNull($s['issuer']['phone']);
        $this->assertSame('Wuppertal', $s['issuer']['city']);
    }
}
