<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Artikel" icon="heroicon-o-squares-2x2" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Artikel'],
        ]">
            <x-slot name="left">
                <div class="w-40">
                    <x-nx-input-select
                        name="filter"
                        size="sm"
                        :options="[
                            ['value' => 'active', 'label' => 'Verfügbar'],
                            ['value' => 'inactive', 'label' => 'Nicht verfügbar'],
                        ]"
                        :nullable="true"
                        nullLabel="Alle Artikel"
                        wire:model.live="filter"
                    />
                </div>
            </x-slot>

            <x-nx-dropdown label="Aktionen">
                <x-nx-dropdown-item wire:click="openCategoryForm()">
                    @svg('heroicon-o-plus', 'w-4 h-4')
                    <span>Kategorie</span>
                </x-nx-dropdown-item>
                <x-nx-dropdown-item wire:click="create()">
                    @svg('heroicon-o-plus', 'w-4 h-4')
                    <span>Artikel ohne Kategorie</span>
                </x-nx-dropdown-item>
            </x-nx-dropdown>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="space-y-5" x-data="{ bild: { offen: false, src: '', name: '' } }">

    @include('webshop::partials.bild-lightbox')

    @if (session('webshop.flash'))
        <x-nx-callout variant="success">{{ session('webshop.flash') }}</x-nx-callout>
    @endif
    @error('list')
        <x-nx-callout variant="danger">{{ $message }}</x-nx-callout>
    @enderror

    @if ($this->groups->isEmpty())
        <x-nx-card>
            <x-nx-empty icon="heroicon-o-squares-2x2">
                <span class="text-sm font-medium text-[color:var(--nx-text)]">Noch keine Kategorien</span>
                <span class="mt-1 block">Lege zuerst eine Kategorie an, dann Artikel.</span>
            </x-nx-empty>
        </x-nx-card>
    @endif

    @foreach ($this->groups as $g)
        @php $cat = $g->category; @endphp
        <x-nx-card flush wire:key="cat-{{ $cat?->id ?? 'ohne' }}">
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-tag', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">{{ $cat?->name ?? 'Ohne Kategorie' }}</h2>
                <span class="text-xs tabular-nums text-[color:var(--nx-faint)]">{{ $g->products->count() }}</span>
                <div class="ml-auto flex items-center gap-1">
                    <x-nx-button variant="primary" wire:click="create({{ $cat?->id ?? 'null' }})">
                        @svg('heroicon-o-plus', 'w-4 h-4')
                        <span>Artikel</span>
                    </x-nx-button>
                    @if ($cat)
                        <x-nx-button icon variant="ghost" wire:click="openCategoryForm({{ $cat->id }})" title="Kategorie bearbeiten">
                            @svg('heroicon-o-pencil', 'w-4 h-4')
                        </x-nx-button>
                        <button type="button" wire:click="deleteCategory({{ $cat->id }})" wire:confirm="Kategorie wirklich löschen?" title="Löschen"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-[color:var(--nx-danger)] transition-colors hover:bg-[rgba(224,49,49,.08)]">
                            @svg('heroicon-o-trash', 'w-4 h-4')
                        </button>
                    @endif
                </div>
            </div>

            <div>
                @foreach ($g->products as $item)
                    <div wire:key="item-{{ $item->id }}" class="group flex items-center border-b border-[color:var(--nx-line)] px-4 py-2.5 transition-colors last:border-0 hover:bg-[color:var(--nx-hover)]">
                        @if ($item->image_context_file_id && $item->imageFile)
                            <button type="button"
                                    class="ws-bild-knopf mr-3 h-12 w-12 shrink-0"
                                    @click="bild = { offen: true, src: @js($item->imageUrl('medium_1_1')), name: @js($item->name) }"
                                    aria-label="Bild von {{ $item->name }} groß ansehen">
                                <img src="{{ $item->imageUrl('thumbnail_1_1') }}" alt="" class="h-12 w-12 object-cover" />
                                <span class="ws-bild-lupe">@svg('heroicon-o-magnifying-glass-plus', 'w-5 h-5')</span>
                            </button>
                        @else
                            <div class="mr-3 flex h-12 w-12 shrink-0 items-center justify-center rounded-[8px] bg-[color:var(--nx-bg)] text-[color:var(--nx-faint)]">
                                @svg('heroicon-o-photo', 'w-5 h-5 opacity-40')
                            </div>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-sm font-medium text-[color:var(--nx-text)]">{{ $item->name }}</span>
                                @if ($item->size_label)
                                    <span class="text-xs text-[color:var(--nx-muted)]">{{ $item->size_label }}</span>
                                @endif
                                @if ($item->is_vegan)
                                    <x-nx-badge variant="success">Vegan</x-nx-badge>
                                @elseif ($item->is_vegetarian)
                                    <x-nx-badge variant="success">Vegetarisch</x-nx-badge>
                                @endif
                                @if (! $item->is_active)
                                    <x-nx-badge>Nicht verfügbar</x-nx-badge>
                                @endif
                            </div>
                            @if ($item->description)
                                <p class="m-0 mt-0.5 text-xs text-[color:var(--nx-muted)]">{{ $item->description }}</p>
                            @endif
                            @if ($item->variants->isNotEmpty())
                                <p class="m-0 mt-0.5 text-xs text-[color:var(--nx-muted)]">
                                    Sorten: {{ $item->variants->map(fn ($v) => $v->name . ($v->price_cents !== null ? ' (' . number_format($v->price_cents / 100, 2, ',', '.') . ' €)' : '') . ($v->is_active ? '' : ' – aus'))->implode(', ') }}
                                </p>
                            @endif
                            @if ($item->allergens->isNotEmpty() || $item->additives->isNotEmpty())
                                <p class="m-0 mt-0.5 text-[11px] text-[color:var(--nx-faint)]">
                                    {{ $item->allergens->pluck('code')->merge($item->additives->pluck('code'))->filter()->map(fn ($c) => "($c)")->implode(' ') }}
                                </p>
                            @endif
                        </div>
                        <div class="ml-4 flex shrink-0 items-center justify-end gap-1">
                            <span class="mr-2 whitespace-nowrap text-sm font-semibold tabular-nums text-[color:var(--nx-text)]">
                                {{ number_format($item->price_cents / 100, 2, ',', '.') }} €
                            </span>

                            {{-- Sichtbare Kernaktion wie „Zurückziehen“ in PausePlus:
                                 Verfügbarkeit schalten, ohne das Formular zu öffnen. --}}
                            @if ($item->is_active)
                                <x-nx-button wire:click="toggleActive({{ $item->id }})">Deaktivieren</x-nx-button>
                            @else
                                <x-nx-button wire:click="toggleActive({{ $item->id }})">Aktivieren</x-nx-button>
                            @endif

                            <div class="flex items-center gap-0.5 opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
                                <x-nx-button icon variant="ghost" wire:click="edit({{ $item->id }})" title="Bearbeiten">
                                    @svg('heroicon-o-pencil', 'w-4 h-4')
                                </x-nx-button>
                                <button type="button" wire:click="delete({{ $item->id }})" wire:confirm="Artikel wirklich löschen? Bestehende Bestellungen behalten ihre Positionen." title="Löschen"
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-[6px] text-[color:var(--nx-danger)] transition-colors hover:bg-[rgba(224,49,49,.08)]">
                                    @svg('heroicon-o-trash', 'w-4 h-4')
                                </button>
                            </div>
                        </div>
                    </div>
                @endforeach

                @if ($g->products->isEmpty())
                    <x-nx-empty icon="heroicon-o-inbox">{{ $filter !== '' ? 'Keine Artikel mit diesem Status.' : 'Keine Artikel vorhanden.' }}</x-nx-empty>
                @endif
            </div>
        </x-nx-card>
    @endforeach

    {{-- Kategorie-Modal --}}
    <x-nx-modal size="sm" wire:model="showCategoryForm">
        <x-slot name="header">
            <h3 class="m-0 text-base font-semibold leading-tight text-[color:var(--nx-text)]">
                {{ $editCategoryId ? 'Kategorie bearbeiten' : 'Neue Kategorie' }}
            </h3>
        </x-slot>

        <div class="space-y-3">
            <x-nx-input-text name="categoryName" label="Name" wire:model="categoryName" required errorKey="categoryName" />
            <x-nx-input-textarea name="categoryDescription" label="Beschreibung" wire:model="categoryDescription" rows="2" />
        </div>

        <x-slot name="footer">
            <x-nx-button wire:click="$set('showCategoryForm', false)">Abbrechen</x-nx-button>
            <x-nx-button variant="primary" wire:click="saveCategory" wire:loading.attr="disabled" wire:target="saveCategory">Speichern</x-nx-button>
        </x-slot>
    </x-nx-modal>

    {{-- Artikel-Modal --}}
    <x-nx-modal size="md" wire:model="showForm">
        <x-slot name="header">
            <h3 class="m-0 text-base font-semibold leading-tight text-[color:var(--nx-text)]">
                {{ $editId ? 'Artikel bearbeiten' : 'Neuer Artikel' }}
            </h3>
            <p class="m-0 mt-1 text-xs text-[color:var(--nx-muted)]">Preis brutto inkl. Pfand. In einer Aktion kann er abweichen – das steht im Sortiment der Aktion.</p>
        </x-slot>

        @if ($showForm)
        <div class="space-y-4" x-data x-on:webshop-product-form-reset.window="$nextTick(() => $refs.itemName?.querySelector('input')?.focus())">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-nx-input-select
                        name="form.category_id"
                        label="Kategorie"
                        :options="$this->categories->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name])->all()"
                        :nullable="true"
                        nullLabel="— ohne Kategorie —"
                        wire:model="form.category_id"
                    />
                </div>
                <div class="sm:col-span-2" x-ref="itemName">
                    <x-nx-input-text name="form.name" label="Name" wire:model="form.name" required />
                </div>
                <div class="sm:col-span-2">
                    <x-nx-input-textarea name="form.description" label="Beschreibung" wire:model="form.description" rows="2" />
                </div>
                <x-nx-input-text name="form.size_label" label="Größe" wire:model="form.size_label" placeholder="z. B. 0,75 l · Platte mit 10 Hälften" />
                <x-nx-input-text name="form.sku" label="Artikelnummer" wire:model="form.sku" placeholder="optional" />
                <x-nx-input-text name="form.price" label="Preis (€)" wire:model="form.price" placeholder="3,50" required />
                <x-nx-input-select
                    name="form.tax_rate"
                    label="MwSt. (%)"
                    :options="collect(config('webshop.tax_rates', [7, 19]))->map(fn ($r) => ['value' => (string) (0 + $r), 'label' => (0 + $r) . ' %'])->all()"
                    wire:model="form.tax_rate"
                />
            </div>

            {{-- Produktbild (1:1) – erscheint auch auf der Bestellseite. --}}
            <div>
                <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Produktbild (quadratisch)</label>
                <div class="flex items-start gap-3">
                    @if ($image && ! $errors->has('image'))
                        <img src="{{ $image->temporaryUrl() }}" alt="" class="h-20 w-20 shrink-0 rounded-lg object-cover" />
                    @elseif ($this->editing?->image_context_file_id && $this->editing->imageFile)
                        <div class="relative shrink-0">
                            <img src="{{ $this->editing->imageUrl('thumbnail_1_1') }}" alt="" class="h-20 w-20 rounded-lg object-cover" />
                            <button wire:click="removeImage" wire:confirm="Bild entfernen?" type="button"
                                class="absolute -right-1 -top-1 rounded-full bg-black/60 px-1.5 text-xs text-white hover:bg-black/80">✕</button>
                        </div>
                    @endif
                    <div class="flex-1">
                        @include('webshop::partials.datei-upload', [
                            'model' => 'image',
                            'hint'  => 'JPG, PNG oder WebP · max. 20 MB (keine HEIC-Fotos vom iPhone).',
                        ])
                    </div>
                </div>
            </div>

            <div>
                <x-nx-input-textarea name="variantsText" label="Sorten" rows="3" wire:model="variantsText"
                    placeholder="Falafel&#10;Hähnchen; 7,50" />
                <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">Eine je Zeile. Mit „; Preis“, wenn eine Sorte anders kostet, mit „; aus“ zum Abschalten. Leer = keine Sorten.</p>
            </div>

            <div class="flex flex-wrap gap-x-5 gap-y-2">
                <x-nx-input-checkbox name="form.is_active" label="Verfügbar" wire:model="form.is_active" />
                <x-nx-input-checkbox name="form.is_vegetarian" label="Vegetarisch" wire:model="form.is_vegetarian" />
                <x-nx-input-checkbox name="form.is_vegan" label="Vegan" wire:model="form.is_vegan" />
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Allergene</label>
                @include('webshop::partials.tag-select', [
                    'options'     => $this->allergenList,
                    'selected'    => $allergens,
                    'toggle'      => 'toggleAllergen',
                    'accent'      => 'warning',
                    'placeholder' => 'Allergene auswählen…',
                    'key'         => 'allergens',
                ])
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-[color:var(--nx-text)]">Zusatzstoffe</label>
                @include('webshop::partials.tag-select', [
                    'options'     => $this->additiveList,
                    'selected'    => $additives,
                    'toggle'      => 'toggleAdditive',
                    'accent'      => 'info',
                    'placeholder' => 'Zusatzstoffe auswählen…',
                    'key'         => 'additives',
                ])
            </div>

            @error('product')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
        </div>
        @endif

        <x-slot name="footer">
            {{-- Während gespeichert wird, sind die Knöpfe aus: Ein Bild wird
                 beim Hochladen nach WebP umgerechnet, das dauert spürbar – ein
                 zweiter Klick legte in PausePlus den Eintrag doppelt an. --}}
            <span wire:loading.flex wire:target="save, image" class="mr-auto items-center gap-1.5 text-xs text-[color:var(--nx-muted)]">
                @svg('heroicon-o-arrow-path', 'w-3.5 h-3.5 animate-spin')
                Wird gespeichert…
            </span>
            <x-nx-button wire:click="$set('showForm', false)">Abbrechen</x-nx-button>
            @unless ($editId)
                <x-nx-button wire:click="save(true)" wire:loading.attr="disabled" wire:loading.class="opacity-50 pointer-events-none" wire:target="save, image">Speichern &amp; Neu</x-nx-button>
            @endunless
            <x-nx-button variant="primary" wire:click="save" wire:loading.attr="disabled" wire:loading.class="opacity-50 pointer-events-none" wire:target="save, image">Speichern</x-nx-button>
        </x-slot>
    </x-nx-modal>

    </div>
    </x-ui-page-container>
</x-ui-page>
