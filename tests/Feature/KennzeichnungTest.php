<?php

namespace Platform\Webshop\Tests\Feature;

use Platform\Webshop\Models\Allergen;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Support\StandardLegende;
use Platform\Webshop\Tests\TestCase;

/**
 * Allergene & Zusatzstoffe pflegen, wie es die Seite in den Einstellungen tut.
 */
class KennzeichnungTest extends TestCase
{
    public function test_umbenennen_behaelt_die_zuordnung_am_artikel(): void
    {
        $this->ok('webshop.allergens.bulk.POST', ['items' => [['code' => 'A', 'name' => 'Gluten']]]);
        $p = $this->ok('webshop.products.POST', ['name' => 'Brötchen', 'price' => '2,00', 'tax_rate' => 7, 'allergen_codes' => ['A']]);

        $this->ok('webshop.allergens.bulk.POST', ['items' => [['code' => 'A1', 'name' => 'Weizen', 'previous_code' => 'A']]]);

        $this->assertSame(['A1'], Product::find($p['id'])->allergens->pluck('code')->all());
        $this->assertSame(1, Allergen::count());
    }

    public function test_umbenennen_auf_vorhandenes_kuerzel_rollt_alles_zurueck(): void
    {
        $this->ok('webshop.allergens.bulk.POST', ['items' => [['code' => 'A', 'name' => 'Gluten'], ['code' => 'C', 'name' => 'Ei']]]);

        $r = $this->tool('webshop.allergens.bulk.POST', ['items' => [
            ['code' => 'G', 'name' => 'Milch'],
            ['code' => 'C', 'name' => 'Ei', 'previous_code' => 'A'],
        ]]);

        $this->assertSame('VALIDATION_ERROR', $r->errorCode);
        $this->assertSame(['A', 'C'], Allergen::orderBy('code')->pluck('code')->all(), 'auch G nicht angelegt');
    }

    public function test_standard_legende_ergaenzt_nur_was_fehlt(): void
    {
        $this->ok('webshop.allergens.bulk.POST', ['items' => [['code' => 'A', 'name' => 'Eigener Text']]]);

        $r = $this->ok('webshop.allergens.bulk.POST', ['items' => StandardLegende::allergens(), 'only_missing' => true]);

        $this->assertSame(count(StandardLegende::allergens()) - 1, $r['created_count']);
        $this->assertSame('Eigener Text', Allergen::where('code', 'A')->value('name'));

        $nochmal = $this->ok('webshop.allergens.bulk.POST', ['items' => StandardLegende::allergens(), 'only_missing' => true]);
        $this->assertSame(0, $nochmal['created_count']);
    }
}
