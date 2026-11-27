<?php

namespace Platform\Webshop\Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Platform\Core\Models\User;
use Platform\Webshop\Livewire\Concerns\NutztWerkzeuge;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Support\Eingabe;
use Platform\Webshop\Tests\TestCase;

/**
 * Pflegeoberfläche: was sich ohne Livewire prüfen lässt – das Einlesen von
 * Freitext und der Weg über die Werkzeuge im Team des Nutzers.
 */
class PflegeTest extends TestCase
{
    public function test_uhrzeiten_verstehen_was_leute_tippen(): void
    {
        $this->assertSame(['12:00', '13:00', '14:30', '09:15'], Eingabe::uhrzeiten('12:00, 13.00 1430;9:15'));
        $this->assertSame(['12:00'], Eingabe::uhrzeiten('12, 12:00'));

        foreach (['25:00', '12:60', 'mittags', ''] as $falsch) {
            try {
                Eingabe::uhrzeiten($falsch);
                $this->fail("„{$falsch}“ hätte abgelehnt werden müssen.");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_staende_aus_excel_oder_mit_semikolon(): void
    {
        $this->assertSame([
            ['number' => 'A12', 'company' => 'Brautmoden Schmidt', 'area' => null],
            ['number' => 'B3', 'company' => 'Foto Klick', 'area' => 'Halle 2'],
            ['number' => 'C1', 'company' => null, 'area' => null],
        ], Eingabe::staende("A12; Brautmoden Schmidt\n\nB3\tFoto Klick\tHalle 2\r\nC1"));
    }

    public function test_sorten_mit_preis_und_abgeschaltet(): void
    {
        $this->assertSame([
            ['name' => 'Falafel'],
            ['name' => 'Hähnchen', 'price' => '7,50'],
            ['name' => 'Rind', 'is_active' => false],
        ], Eingabe::sorten("Falafel\nHähnchen; 7,50\n\nRind; aus"));
    }

    public function test_oberflaeche_schreibt_im_team_des_nutzers_und_meldet_fehler(): void
    {
        $user = new class extends User {
            public $currentTeam;
        };
        $user->id = 1;
        $user->currentTeam = (object) ['id' => 2];
        Auth::shouldReceive('user')->andReturn($user);
        Auth::shouldReceive('check')->andReturn(true);

        $ui = new class {
            use NutztWerkzeuge;

            public array $errors = [];

            public function addError($key, $msg): void
            {
                $this->errors[$key] = $msg;
            }

            public function rufe(...$a)
            {
                return $this->werkzeug(...$a);
            }
        };

        $r = $ui->rufe('webshop.shops.POST', ['name' => 'Sommerfest', 'first_day' => '2027-06-01', 'order_deadline_at' => '2027-05-30 18:00']);
        $this->assertSame(2, Shop::withoutGlobalScope('team')->find($r['id'])->team_id, 'Team kommt vom Nutzer, nicht vom Aufrufer');

        $this->assertNull($ui->rufe('webshop.shops.PUT', ['shop' => $r['id'], 'order_deadline_at' => '2027-06-05 12:00'], 'basics'));
        $this->assertStringContainsString('nach dem letzten Aktionstag', $ui->errors['basics']);
    }
}
