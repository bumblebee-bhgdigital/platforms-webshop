<?php

namespace Platform\Webshop\Tests\Feature;

use Platform\Webshop\Models\AccessCode;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Tests\TestCase;

/**
 * Eine Aktion so einrichten, wie es für die HERA 2027 geplant ist – nur über
 * die Werkzeuge, wie es im Betrieb geschieht.
 */
class HeraEinrichtenTest extends TestCase
{
    private function heraAnlegen(): array
    {
        return $this->ok('webshop.shops.POST', [
            'name'              => 'HERA 2027',
            'first_day'         => '2027-01-31',
            'order_deadline_at' => '2027-01-25 23:59',
        ]);
    }

    public function test_aktion_anlegen_ergibt_entwurf_eintaegig_mit_slug(): void
    {
        $shop = $this->heraAnlegen();

        $this->assertSame('draft', $shop['status']);
        $this->assertSame('hera-2027', $shop['slug']);
        $this->assertSame('2027-01-31', $shop['last_day']);
        $this->assertSame('2027-01-25 23:59', $shop['order_deadline']);
        $this->assertFalse($shop['orderable_now']);
    }

    public function test_lieferzeiten_einmal_anlegen_und_wiederholen_ist_harmlos(): void
    {
        $this->heraAnlegen();

        $r = $this->ok('webshop.slots.bulk.POST', ['shop' => 'hera-2027', 'times' => ['12:00', '13:00', '14']]);
        $this->assertSame(3, $r['created_count']);
        $this->assertSame(['12:00', '13:00', '14:00'], array_column($r['created'], 'time_from'));

        $nochmal = $this->ok('webshop.slots.bulk.POST', ['shop' => 'hera-2027', 'times' => ['12:00', '13:00', '14:00']]);
        $this->assertSame(0, $nochmal['created_count']);
        $this->assertCount(3, $nochmal['skipped']);
    }

    public function test_lieferzeit_ausserhalb_der_aktionstage_wird_abgewiesen(): void
    {
        $this->heraAnlegen();

        $r = $this->tool('webshop.slots.bulk.POST', ['shop' => 'hera-2027', 'dates' => ['2027-02-01'], 'times' => ['12:00']]);

        $this->assertFalse($r->success);
        $this->assertSame('VALIDATION_ERROR', $r->errorCode);
        $this->assertStringContainsString('außerhalb der Aktionstage', $r->error);
    }

    public function test_mehrtaegige_aktion_bekommt_slots_an_jedem_tag(): void
    {
        $this->ok('webshop.shops.POST', ['name' => 'Messe', 'first_day' => '2027-03-06', 'last_day' => '2027-03-07']);

        $r = $this->ok('webshop.slots.bulk.POST', ['shop' => 'messe', 'times' => ['12:00', '13:00']]);

        $this->assertSame(4, $r['created_count']);
        $this->assertSame(['2027-03-06', '2027-03-06', '2027-03-07', '2027-03-07'], array_column($r['created'], 'date'));
    }

    public function test_sortiment_aus_der_artikelliste_mit_sorten_und_kennzeichnung(): void
    {
        $this->heraAnlegen();
        $this->ok('webshop.allergens.bulk.POST', ['items' => [
            ['code' => 'A1', 'name' => 'Weizen'], ['code' => 'G', 'name' => 'Milch und Milcherzeugnisse'],
        ]]);
        $this->ok('webshop.additives.bulk.POST', ['items' => [['code' => '12', 'name' => 'Koffeinhaltig']]]);

        $r = $this->ok('webshop.products.bulk.POST', ['shop' => 'hera-2027', 'products' => [
            ['category' => 'Speisen', 'name' => 'Wrap', 'price' => '6,50', 'tax_rate' => 7,
                'variants' => ['Hähnchen', ['name' => 'Falafel', 'price' => 6.0]], 'allergen_codes' => 'A1, g, X9'],
            ['category' => 'Kalte Getränke', 'name' => 'Pepsi', 'price' => 3.2, 'tax_rate' => 19, 'size_label' => '0,5 l PET', 'additive_codes' => ['12']],
            ['category' => 'Speisen', 'name' => 'Ohne Steuersatz', 'price' => 1],
            ['category' => 'Speisen', 'name' => 'Falscher Satz', 'price' => 1, 'tax_rate' => 16],
        ]]);

        $this->assertSame(2, $r['created_count']);
        $this->assertSame(2, $r['failed_count']);
        $this->assertSame(['X9'], $r['created'][0]['unknown_allergens'], 'Ein unbekanntes Kürzel muss auffallen, nicht verschwinden.');
        $this->assertSame(['Hähnchen', 'Falafel'], $r['created'][0]['variants']);

        $produkte = collect($this->ok('webshop.products.GET')['products'])->keyBy('name');
        $this->assertSame(6.5, $produkte['Wrap']['price']);
        $this->assertSame(['A1', 'G'], $produkte['Wrap']['allergen_codes']);
        $this->assertSame([null, 6.0], array_column($produkte['Wrap']['variants'], 'price'));
        $this->assertSame('Kalte Getränke', $produkte['Pepsi']['category']);

        $shop = $this->ok('webshop.shops.GET', ['shop' => 'hera-2027']);
        $this->assertSame(['Wrap', 'Pepsi'], array_column($shop['products'], 'name'));
    }

    public function test_sorten_behalten_beim_aendern_ihre_id(): void
    {
        $p  = $this->ok('webshop.products.POST', ['name' => 'Tee', 'price' => 2.5, 'tax_rate' => 19, 'variants' => ['Pfefferminz', 'Schwarz']]);
        $id = $p['variants'][0]['id'];

        $neu = $this->ok('webshop.products.PUT', ['product_id' => $p['id'], 'variants' => ['Pfefferminz', 'Grün']]);

        $this->assertSame($id, $neu['variants'][0]['id']);
        $this->assertSame(['Pfefferminz', 'Grün'], array_column($neu['variants'], 'name'));
    }

    public function test_oeffnen_verlangt_lieferzeit_und_sortiment(): void
    {
        $this->heraAnlegen();

        $r = $this->tool('webshop.shops.PUT', ['shop' => 'hera-2027', 'status' => 'open']);
        $this->assertFalse($r->success);
        $this->assertStringContainsString('Lieferzeit', $r->error);

        $this->ok('webshop.slots.bulk.POST', ['shop' => 'hera-2027', 'times' => ['12:00']]);
        $p = $this->ok('webshop.products.POST', ['name' => 'Muffin', 'price' => 3, 'tax_rate' => 7]);

        $r = $this->tool('webshop.shops.PUT', ['shop' => 'hera-2027', 'status' => 'open']);
        $this->assertFalse($r->success);
        $this->assertStringContainsString('Produkt', $r->error);

        $this->ok('webshop.shops.products.PUT', ['shop' => 'hera-2027', 'items' => [['product_id' => $p['id']]]]);
        $shop = $this->ok('webshop.shops.PUT', ['shop' => 'hera-2027', 'status' => 'open']);

        $this->assertTrue($shop['orderable_now']);
    }

    public function test_sammelcode_wird_unabhaengig_von_schreibweise_gefunden(): void
    {
        $this->heraAnlegen();

        $r    = $this->ok('webshop.access-codes.POST', ['shop' => 'hera-2027', 'code' => 'HERA2027', 'label' => 'Alle Aussteller']);
        $code = $r['access_codes'][0];

        $this->assertTrue($code['shared']);
        $this->assertNull($code['max_uses']);

        $shop = Shop::where('slug', 'hera-2027')->first();
        $this->assertNotNull(AccessCode::findForShop($shop, ' hera 2027 '));

        $doppelt = $this->tool('webshop.access-codes.POST', ['shop' => 'hera-2027', 'code' => 'Hera2027']);
        $this->assertSame('DUPLICATE', $doppelt->errorCode);
    }

    public function test_gesperrter_code_gilt_nicht_mehr(): void
    {
        $this->heraAnlegen();
        $code = $this->ok('webshop.access-codes.POST', ['shop' => 'hera-2027', 'code' => 'HERA2027'])['access_codes'][0];

        $gesperrt = $this->ok('webshop.access-codes.PUT', ['access_code_id' => $code['id'], 'revoked' => true]);

        $this->assertFalse($gesperrt['usable_now']);
        $this->assertSame('revoked', $gesperrt['blocker']);
    }

    public function test_zufaellige_einzelcodes_sind_einmal_nutzbar_und_verschieden(): void
    {
        $this->heraAnlegen();

        $codes = $this->ok('webshop.access-codes.POST', ['shop' => 'hera-2027', 'count' => 25])['access_codes'];

        $this->assertCount(25, array_unique(array_column($codes, 'code')));
        $this->assertSame([1], array_values(array_unique(array_column($codes, 'max_uses'))));
        $this->assertDoesNotMatchRegularExpression('/[01OIL]/', implode('', array_column($codes, 'code')));
    }

    public function test_standliste_in_natuerlicher_reihenfolge_und_ersetzen_deaktiviert(): void
    {
        $this->heraAnlegen();

        $r = $this->ok('webshop.stands.bulk.POST', ['shop' => 'hera-2027', 'stands' => [
            ['number' => 'A10', 'company' => 'Brautmoden Meyer'],
            ['number' => 'A2', 'company' => 'Ringe & Co'],
            ['number' => 'B1'],
            ['number' => 'a2', 'company' => 'doppelt'],
            ['number' => ''],
        ]]);

        $this->assertSame(3, $r['created']);
        $this->assertCount(2, $r['failed']);
        $this->assertSame(['A2', 'A10', 'B1'], array_column($this->ok('webshop.stands.GET', ['shop' => 'hera-2027'])['stands'], 'number'));

        $r = $this->ok('webshop.stands.bulk.POST', ['shop' => 'hera-2027', 'mode' => 'replace', 'stands' => [
            ['number' => 'A2', 'company' => 'Ringe & Co KG'],
        ]]);

        $this->assertSame(1, $r['updated']);
        $this->assertSame(2, $r['deactivated']);
        $aktiv = $this->ok('webshop.stands.GET', ['shop' => 'hera-2027', 'active' => true])['stands'];
        $this->assertSame([['A2', 'Ringe & Co KG']], array_map(fn ($s) => [$s['number'], $s['company']], $aktiv));
    }

    public function test_fremdes_team_sieht_und_aendert_nichts(): void
    {
        $shop = $this->heraAnlegen();
        $p    = $this->ok('webshop.products.POST', ['name' => 'Muffin', 'price' => 3, 'tax_rate' => 7]);

        $this->assertSame(0, $this->ok('webshop.shops.GET', [], teamId: 2)['count']);
        $this->assertSame('NOT_FOUND', $this->tool('webshop.shops.PUT', ['shop' => $shop['uuid'], 'name' => 'Gekapert'], teamId: 2)->errorCode);
        $this->assertSame('NOT_FOUND', $this->tool('webshop.products.PUT', ['product_id' => $p['id'], 'price' => 0], teamId: 2)->errorCode);

        // Eigene Aktion des fremden Teams, fremdes Produkt hineinlegen:
        $this->ok('webshop.shops.POST', ['name' => 'Eigenes', 'first_day' => '2027-02-01'], teamId: 2);
        $r = $this->tool('webshop.shops.products.PUT', ['shop' => 'eigenes', 'items' => [['product_id' => $p['id']]]], teamId: 2);
        $this->assertSame('NOT_FOUND', $r->errorCode);
    }

    public function test_nur_entwuerfe_lassen_sich_loeschen(): void
    {
        $this->heraAnlegen();
        $this->ok('webshop.shops.PUT', ['shop' => 'hera-2027', 'status' => 'announced']);

        $this->assertSame('NOT_DRAFT', $this->tool('webshop.shops.DELETE', ['shop' => 'hera-2027'])->errorCode);
    }

    public function test_jedes_werkzeug_hat_namen_beschreibung_und_schema(): void
    {
        $namen = [];

        foreach (\Platform\Webshop\WebshopServiceProvider::tools() as $tool) {
            $this->assertMatchesRegularExpression('/^webshop\.[a-z-]+(\.[a-z-]+)*\.(GET|POST|PUT|DELETE)$/', $tool->getName());
            $this->assertNotEmpty($tool->getDescription());
            $this->assertSame('object', $tool->getSchema()['type']);
            $namen[] = $tool->getName();
        }

        $this->assertSame(count($namen), count(array_unique($namen)), 'Werkzeugnamen müssen eindeutig sein.');
    }
}
