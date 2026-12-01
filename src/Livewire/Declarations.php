<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Platform\Webshop\Livewire\Concerns\NutztWerkzeuge;
use Platform\Webshop\Models\Additive;
use Platform\Webshop\Models\Allergen;
use Platform\Webshop\Support\StandardLegende;

/**
 * Allergene und Zusatzstoffe des Teams – wie die Seite in PausePlus: zwei
 * Listen nebeneinander, oben anlegen, in der Zeile bearbeiten. Beim ersten
 * Öffnen wird die Standard-Legende übernommen.
 *
 * Geschrieben wird über die Werkzeuge (webshop.allergens|additives.*), also
 * mit denselben Regeln wie über MCP.
 */
class Declarations extends Component
{
    use NutztWerkzeuge;

    public string $newAllergenCode = '';

    public string $newAllergenName = '';

    public string $newAdditiveCode = '';

    public string $newAdditiveName = '';

    /** Kürzel des Eintrags, der gerade bearbeitet wird */
    #[Locked]
    public ?string $editingAllergen = null;

    public string $editAllergenCode = '';

    public string $editAllergenName = '';

    #[Locked]
    public ?string $editingAdditive = null;

    public string $editAdditiveCode = '';

    public string $editAdditiveName = '';

    public function mount(): void
    {
        if (Allergen::query()->doesntExist() && Additive::query()->doesntExist()) {
            $this->standard(still: true);
        }
    }

    /** Natürlich sortiert: A, A1, A2 … und 1, 1.1, 2 … 10. */
    #[Computed]
    public function allergens(): Collection
    {
        return Allergen::query()->get()->sort(fn ($a, $b) => strnatcasecmp($a->code, $b->code))->values();
    }

    #[Computed]
    public function additives(): Collection
    {
        return Additive::query()->get()->sort(fn ($a, $b) => strnatcasecmp($a->code, $b->code))->values();
    }

    public function loadStandard(): void
    {
        $this->standard();
    }

    protected function standard(bool $still = false): void
    {
        $a = $this->werkzeug('webshop.allergens.bulk.POST', ['items' => StandardLegende::allergens(), 'only_missing' => true], 'list');
        $z = $this->werkzeug('webshop.additives.bulk.POST', ['items' => StandardLegende::additives(), 'only_missing' => true], 'list');

        unset($this->allergens, $this->additives);

        if (! $still && $a !== null && $z !== null) {
            $this->gemeldet("Standard-Legende übernommen ({$a['created_count']} Allergene, {$z['created_count']} Zusatzstoffe neu).");
        }
    }

    // ── Allergene ──────────────────────────────────────────────────────

    public function addAllergen(): void
    {
        $this->anlegen('allergens', 'newAllergenCode', 'newAllergenName');
    }

    public function editAllergen(string $code): void
    {
        $a = Allergen::query()->where('code', $code)->firstOrFail();
        $this->resetErrorBag();
        $this->editingAllergen  = $a->code;
        $this->editAllergenCode = $a->code;
        $this->editAllergenName = $a->name;
    }

    public function updateAllergen(): void
    {
        if ($this->aendern('allergens', $this->editingAllergen, 'editAllergenCode', 'editAllergenName')) {
            $this->editingAllergen = null;
        }
    }

    public function deleteAllergen(string $code): void
    {
        $this->loeschen('allergens', $code);
    }

    // ── Zusatzstoffe ───────────────────────────────────────────────────

    public function addAdditive(): void
    {
        $this->anlegen('additives', 'newAdditiveCode', 'newAdditiveName');
    }

    public function editAdditive(string $code): void
    {
        $z = Additive::query()->where('code', $code)->firstOrFail();
        $this->resetErrorBag();
        $this->editingAdditive  = $z->code;
        $this->editAdditiveCode = $z->code;
        $this->editAdditiveName = $z->name;
    }

    public function updateAdditive(): void
    {
        if ($this->aendern('additives', $this->editingAdditive, 'editAdditiveCode', 'editAdditiveName')) {
            $this->editingAdditive = null;
        }
    }

    public function deleteAdditive(string $code): void
    {
        $this->loeschen('additives', $code);
    }

    // ── gemeinsam ──────────────────────────────────────────────────────

    protected function anlegen(string $art, string $codeFeld, string $nameFeld): void
    {
        $this->validate([
            $codeFeld => 'required|string|max:10',
            $nameFeld => 'required|string|max:255',
        ], [], [$codeFeld => 'Code', $nameFeld => 'Bezeichnung']);

        $code   = trim($this->{$codeFeld});
        $klasse = $art === 'allergens' ? Allergen::class : Additive::class;

        // Das Werkzeug würde den Namen eines vorhandenen Eintrags still
        // überschreiben – beim Anlegen ist das eher ein Tippfehler als Absicht.
        if ($klasse::query()->where('code', mb_strtoupper($code))->exists()) {
            $this->addError($codeFeld, "Kürzel {$code} gibt es schon.");

            return;
        }

        $r = $this->werkzeug("webshop.{$art}.bulk.POST", ['items' => [['code' => $code, 'name' => trim($this->{$nameFeld})]]], $codeFeld);

        if ($r !== null) {
            $this->reset($codeFeld, $nameFeld);
            unset($this->allergens, $this->additives);
        }
    }

    protected function aendern(string $art, ?string $vorher, string $codeFeld, string $nameFeld): bool
    {
        if ($vorher === null) {
            return false;
        }

        $this->validate([
            $codeFeld => 'required|string|max:10',
            $nameFeld => 'required|string|max:255',
        ], [], [$codeFeld => 'Code', $nameFeld => 'Bezeichnung']);

        $r = $this->werkzeug("webshop.{$art}.bulk.POST", ['items' => [[
            'code'          => trim($this->{$codeFeld}),
            'name'          => trim($this->{$nameFeld}),
            'previous_code' => $vorher,
        ]]], $codeFeld);

        unset($this->allergens, $this->additives);

        return $r !== null;
    }

    protected function loeschen(string $art, string $code): void
    {
        // force: Die Rückfrage in der Oberfläche sagt schon, dass die
        // Kennzeichnung dann auch an den Artikeln verschwindet.
        $this->werkzeug("webshop.{$art}.DELETE", ['code' => $code, 'force' => true], 'list');
        unset($this->allergens, $this->additives);
    }

    public function render()
    {
        return view('webshop::livewire.declarations')->layout('platform::layouts.app');
    }
}
