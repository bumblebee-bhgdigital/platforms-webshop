<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Platform\Webshop\Livewire\Concerns\NutztWerkzeuge;
use Platform\Webshop\Models\Additive;
use Platform\Webshop\Models\Allergen;
use Platform\Webshop\Models\Category;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Support\Eingabe;
use Platform\Webshop\Support\Money;

/**
 * Artikel des Teams – unabhängig von einer Aktion. Welche davon in einer
 * Aktion zu haben sind (und zu welchem Preis), steht im Sortiment der Aktion.
 *
 * Aufbau wie die Artikel in PausePlus: je Kategorie eine Karte, darin die
 * Artikel als Zeilen; Anlegen und Bearbeiten im Modal. Ohne Freigabe und
 * Bundles – die gibt es im Webshop nicht.
 */
class Products extends Component
{
    use NutztWerkzeuge;
    use WithFileUploads;

    /** '' = alle, 'active' = verfügbar, 'inactive' = nicht verfügbar */
    #[Url(as: 'status')]
    public string $filter = '';

    // Artikel-Modal
    public bool $showForm = false;

    #[Locked]
    public ?int $editId = null;

    public array $form = [];

    /** Sorten: eine je Zeile, "Name" oder "Name; Preis" */
    public string $variantsText = '';

    /** Kürzel */
    public array $allergens = [];

    /** Kürzel */
    public array $additives = [];

    /** Neues Produktbild (quadratisch), wird nach dem Speichern hochgeladen. */
    public $image = null;

    // Kategorie-Modal
    public bool $showCategoryForm = false;

    #[Locked]
    public ?int $editCategoryId = null;

    public string $categoryName = '';

    public string $categoryDescription = '';

    /**
     * Kategorien mit ihren Artikeln, dazu eine Gruppe „Ohne Kategorie“,
     * wenn es solche Artikel gibt.
     */
    #[Computed]
    public function groups(): Collection
    {
        $q = Product::query()->with(['variants', 'allergens', 'additives'])->orderBy('sort_order')->orderBy('name');

        if ($this->filter === 'active') {
            $q->where('is_active', true);
        } elseif ($this->filter === 'inactive') {
            $q->where('is_active', false);
        }

        $alle = $q->get();
        // Bilder nur für Artikel, die eins haben – sonst eine leere Abfrage.
        $alle->filter(fn ($p) => $p->image_context_file_id)->load('imageFile.variants');

        $products = $alle->groupBy(fn ($p) => (int) $p->category_id);

        $groups = $this->categories->map(fn ($c) => (object) [
            'category' => $c,
            'products' => $products->get($c->id, collect()),
        ]);

        if ($products->has(0)) {
            $groups->push((object) ['category' => null, 'products' => $products->get(0)]);
        }

        return $groups;
    }

    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->orderBy('sort_order')->orderBy('name')->get();
    }

    #[Computed]
    public function allergenList(): Collection
    {
        return Allergen::query()->orderBy('sort_order')->orderBy('code')->get();
    }

    #[Computed]
    public function additiveList(): Collection
    {
        return Additive::query()->orderBy('sort_order')->orderBy('code')->get();
    }

    // ── Artikel ────────────────────────────────────────────────────────

    public function create(?int $categoryId = null): void
    {
        $this->resetErrorBag();
        $this->editId = null;
        $this->form = [
            'category_id' => $categoryId ? (string) $categoryId : '',
            'name' => '', 'size_label' => '', 'sku' => '', 'description' => '',
            'price' => '', 'tax_rate' => '7', 'is_vegetarian' => false, 'is_vegan' => false, 'is_active' => true,
        ];
        $this->variantsText = '';
        $this->allergens = $this->additives = [];
        $this->image = null;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $p = Product::query()->with(['variants', 'allergens', 'additives'])->findOrFail($id);

        $this->resetErrorBag();
        $this->editId = $p->id;
        $this->form = [
            'category_id'   => $p->category_id ? (string) $p->category_id : '',
            'name'          => $p->name,
            'size_label'    => (string) $p->size_label,
            'sku'           => (string) $p->sku,
            'description'   => (string) $p->description,
            'price'         => Money::input($p->price_cents),
            'tax_rate'      => rtrim(rtrim((string) $p->tax_rate, '0'), '.'),
            'is_vegetarian' => (bool) $p->is_vegetarian,
            'is_vegan'      => (bool) $p->is_vegan,
            'is_active'     => (bool) $p->is_active,
        ];
        $this->variantsText = $p->variants
            ->map(fn ($v) => $v->name . ($v->price_cents !== null ? '; ' . Money::input($v->price_cents) : '') . ($v->is_active ? '' : '; aus'))
            ->implode("\n");
        $this->allergens = $p->allergens->pluck('code')->all();
        $this->additives = $p->additives->pluck('code')->all();
        $this->image = null;
        $this->showForm = true;
    }

    /** Der Artikel im Formular, mit Bild – für die Vorschau. */
    #[Computed]
    public function editing(): ?Product
    {
        if (! $this->editId) {
            return null;
        }

        $p = Product::query()->find($this->editId);
        if ($p?->image_context_file_id) {
            $p->load('imageFile.variants');
        }

        return $p;
    }

    public function updatedImage(): void
    {
        $this->resetErrorBag('image');
        $this->validateOnly('image', ['image' => 'nullable|image|max:20480'], [
            'image.image' => 'Das ist kein Bild (JPG, PNG oder WebP).',
            'image.max'   => 'Das Bild ist größer als 20 MB.',
        ]);
    }

    public function removeImage(): void
    {
        if ($this->editId && ($p = $this->editing)) {
            $p->clearContextImage((int) auth()->user()->currentTeam->id);
            unset($this->editing, $this->groups);
        }
    }

    public function toggleAllergen(string $code): void
    {
        $this->allergens = $this->umschalten($this->allergens, $code);
    }

    public function toggleAdditive(string $code): void
    {
        $this->additives = $this->umschalten($this->additives, $code);
    }

    protected function umschalten(array $liste, string $code): array
    {
        return in_array($code, $liste, true)
            ? array_values(array_diff($liste, [$code]))
            : [...$liste, $code];
    }

    public function save(bool $neu = false): void
    {
        $f = $this->form;

        if ($this->image) {
            $this->validate(['image' => 'image|max:20480'], [
                'image.image' => 'Das ist kein Bild (JPG, PNG oder WebP).',
                'image.max'   => 'Das Bild ist größer als 20 MB.',
            ]);
        }

        if (trim((string) $f['price']) === '') {
            $this->addError('product', 'Bitte einen Preis angeben.');

            return;
        }

        $args = [
            'name'           => trim($f['name']),
            'category_id'    => $f['category_id'] !== '' ? (int) $f['category_id'] : null,
            'size_label'     => trim($f['size_label']) ?: null,
            'sku'            => trim($f['sku']) ?: null,
            'description'    => trim($f['description']) ?: null,
            'price'          => trim((string) $f['price']),
            'tax_rate'       => (float) str_replace(',', '.', $f['tax_rate']),
            'is_vegetarian'  => (bool) $f['is_vegetarian'],
            'is_vegan'       => (bool) $f['is_vegan'],
            'is_active'      => (bool) $f['is_active'],
            'variants'       => Eingabe::sorten($this->variantsText),
            'allergen_codes' => array_values($this->allergens),
            'additive_codes' => array_values($this->additives),
        ];

        $warNeu = ! $this->editId;
        $r = $this->editId
            ? $this->werkzeug('webshop.products.PUT', ['product_id' => $this->editId] + $args, 'product')
            : $this->werkzeug('webshop.products.POST', $args, 'product');

        if ($r === null) {
            return;
        }

        // Bild erst nach dem Artikel: Es hängt an dessen ID. Scheitert nur
        // das Bild, bleibt der Artikel gespeichert und die Meldung sagt es.
        if ($this->image) {
            $id = $this->editId ?: (int) ($r['id'] ?? 0);
            $produkt = $id ? Product::query()->find($id) : null;

            try {
                $produkt?->setContextImage($this->image, 'webshop.product.image', (int) auth()->user()->currentTeam->id, auth()->id());
            } catch (\Throwable $e) {
                report($e);
                $this->addError('list', 'Das Bild konnte nicht gespeichert werden: ' . $e->getMessage() . ' (Der Artikel selbst ist gespeichert.)');
            }
            $this->image = null;
        }

        unset($this->groups, $this->editing);
        $this->gemeldet($warNeu ? 'Artikel „' . $args['name'] . '“ angelegt.' : 'Artikel gespeichert.');

        // „Speichern & Neu“: gleiche Kategorie und MwSt, der Rest leer –
        // so lässt sich eine Liste am Stück eintippen.
        if ($neu && $warNeu) {
            $kategorie = $f['category_id'];
            $mwst      = $f['tax_rate'];
            $this->create($kategorie !== '' ? (int) $kategorie : null);
            $this->form['tax_rate'] = $mwst;
            $this->dispatch('webshop-product-form-reset');

            return;
        }

        $this->showForm = false;
    }

    /** Verfügbar / nicht verfügbar – der Knopf in der Zeile. */
    public function toggleActive(int $id): void
    {
        $p = Product::query()->findOrFail($id);

        if ($this->werkzeug('webshop.products.PUT', ['product_id' => $p->id, 'is_active' => ! $p->is_active], 'list') !== null) {
            unset($this->groups);
        }
    }

    public function delete(int $id): void
    {
        if ($this->werkzeug('webshop.products.DELETE', ['product_id' => $id], 'list') !== null) {
            unset($this->groups);
            $this->gemeldet('Artikel gelöscht.');
        }
    }

    // ── Kategorien ─────────────────────────────────────────────────────

    public function openCategoryForm(?int $id = null): void
    {
        $this->resetErrorBag();
        $c = $id ? Category::query()->findOrFail($id) : null;

        $this->editCategoryId      = $c?->id;
        $this->categoryName        = (string) $c?->name;
        $this->categoryDescription = (string) $c?->description;
        $this->showCategoryForm    = true;
    }

    public function saveCategory(): void
    {
        $name = trim($this->categoryName);

        if ($name === '') {
            $this->addError('categoryName', 'Bitte einen Namen angeben.');

            return;
        }

        $beschreibung = trim($this->categoryDescription) ?: null;

        $r = $this->editCategoryId
            ? $this->werkzeug('webshop.categories.PUT', ['category_id' => $this->editCategoryId, 'name' => $name, 'description' => $beschreibung], 'categoryName')
            : $this->werkzeug('webshop.categories.bulk.POST', ['categories' => [['name' => $name, 'description' => $beschreibung]]], 'categoryName');

        if ($r !== null) {
            $this->showCategoryForm = false;
            unset($this->categories, $this->groups);
            $this->gemeldet($this->editCategoryId ? 'Kategorie gespeichert.' : 'Kategorie „' . $name . '“ angelegt.');
        }
    }

    public function deleteCategory(int $id): void
    {
        if ($this->werkzeug('webshop.categories.DELETE', ['category_id' => $id], 'list') !== null) {
            unset($this->categories, $this->groups);
            $this->gemeldet('Kategorie gelöscht.');
        }
    }

    public function render()
    {
        return view('webshop::livewire.products')->layout('platform::layouts.app');
    }
}
