<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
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
 */
class Products extends Component
{
    use NutztWerkzeuge;

    #[Url(as: 'q')]
    public string $search = '';

    public bool $showForm = false;

    #[Locked]
    public ?int $editId = null;

    public array $form = [];

    /** Sorten: eine je Zeile, "Name" oder "Name; Preis" */
    public string $variantsText = '';

    public array $allergens = [];

    public array $additives = [];

    #[Computed]
    public function products(): Collection
    {
        $q = Product::query()->with(['category', 'variants', 'allergens', 'additives']);

        if (($s = trim($this->search)) !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $s) . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('sku', 'like', $like));
        }

        return $q->get()->sortBy(fn ($p) => [$p->category?->sort_order ?? PHP_INT_MAX, $p->category?->name ?? '', $p->sort_order, $p->name])->values();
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

    public function create(): void
    {
        $this->resetErrorBag();
        $this->editId = null;
        $this->form = [
            'name' => '', 'category' => '', 'size_label' => '', 'sku' => '', 'description' => '',
            'price' => '', 'tax_rate' => '7', 'is_vegetarian' => false, 'is_vegan' => false, 'is_active' => true,
        ];
        $this->variantsText = '';
        $this->allergens = $this->additives = [];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $p = Product::query()->with(['category', 'variants', 'allergens', 'additives'])->findOrFail($id);

        $this->resetErrorBag();
        $this->editId = $p->id;
        $this->form = [
            'name'          => $p->name,
            'category'      => $p->category?->name ?? '',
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
        $this->showForm = true;
    }

    public function save(): void
    {
        $f = $this->form;

        if (trim((string) $f['price']) === '') {
            $this->addError('product', 'Bitte einen Preis angeben.');

            return;
        }

        $sorten = Eingabe::sorten($this->variantsText);

        $args = [
            'name'           => trim($f['name']),
            'category'       => trim($f['category']),
            'size_label'     => trim($f['size_label']) ?: null,
            'sku'            => trim($f['sku']) ?: null,
            'description'    => trim($f['description']) ?: null,
            'price'          => trim((string) $f['price']),
            'tax_rate'       => (float) str_replace(',', '.', $f['tax_rate']),
            'is_vegetarian'  => (bool) $f['is_vegetarian'],
            'is_vegan'       => (bool) $f['is_vegan'],
            'is_active'      => (bool) $f['is_active'],
            'variants'       => $sorten,
            'allergen_codes' => array_values($this->allergens),
            'additive_codes' => array_values($this->additives),
        ];

        if ($args['category'] === '') {
            unset($args['category']);
            $args['category_id'] = null;
        }

        $r = $this->editId
            ? $this->werkzeug('webshop.products.PUT', ['product_id' => $this->editId] + $args, 'product')
            : $this->werkzeug('webshop.products.POST', $args, 'product');

        if ($r !== null) {
            $this->showForm = false;
            unset($this->products, $this->categories);
            $this->gemeldet($this->editId ? 'Artikel gespeichert.' : 'Artikel angelegt.');
        }
    }

    public function delete(): void
    {
        if ($this->editId && $this->werkzeug('webshop.products.DELETE', ['product_id' => $this->editId], 'product') !== null) {
            $this->showForm = false;
            unset($this->products);
            $this->gemeldet('Artikel gelöscht.');
        }
    }

    public function render()
    {
        return view('webshop::livewire.products')->layout('platform::layouts.app');
    }
}
