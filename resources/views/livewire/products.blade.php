@php
    $eur = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
@endphp

<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Artikel" icon="heroicon-o-squares-2x2" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Artikel'],
        ]">
            <x-nx-button variant="primary" wire:click="create">
                @svg('heroicon-o-plus', 'w-4 h-4')<span>Neuer Artikel</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="space-y-4">
        @if (session('webshop.flash'))
            <x-nx-callout variant="success">{{ session('webshop.flash') }}</x-nx-callout>
        @endif

        <div class="flex flex-wrap items-end gap-3">
            <div class="min-w-[200px] flex-1">
                <x-nx-input-text name="search" size="sm" wire:model.live.debounce.300ms="search" placeholder="Artikel suchen" />
            </div>
            <span class="pb-2 text-xs text-[color:var(--nx-faint)]">Welche Artikel eine Aktion anbietet, steht in deren Einrichtung unter „Sortiment“.</span>
        </div>

        <x-nx-card flush>
            <x-nx-table>
                <x-nx-table-header>
                    <x-nx-table-header-cell>Artikel</x-nx-table-header-cell>
                    <x-nx-table-header-cell>Kategorie</x-nx-table-header-cell>
                    <x-nx-table-header-cell>Sorten</x-nx-table-header-cell>
                    <x-nx-table-header-cell align="right">Preis</x-nx-table-header-cell>
                    <x-nx-table-header-cell align="right">MwSt</x-nx-table-header-cell>
                    <x-nx-table-header-cell>Kennzeichnung</x-nx-table-header-cell>
                </x-nx-table-header>
                <x-nx-table-body>
                    @forelse ($this->products as $p)
                        <x-nx-table-row wire:key="p-{{ $p->id }}" wire:click="edit({{ $p->id }})" class="cursor-pointer {{ $p->is_active ? '' : 'opacity-50' }}">
                            <x-nx-table-cell>
                                <span class="font-medium text-[color:var(--nx-text)]">{{ $p->name }}</span>
                                @if ($p->size_label)<span class="text-xs text-[color:var(--nx-faint)]"> · {{ $p->size_label }}</span>@endif
                                @if ($p->is_vegan)<x-nx-badge variant="success">vegan</x-nx-badge>@elseif ($p->is_vegetarian)<x-nx-badge variant="success">vegetarisch</x-nx-badge>@endif
                                @unless ($p->is_active)<x-nx-badge>aus</x-nx-badge>@endunless
                            </x-nx-table-cell>
                            <x-nx-table-cell class="text-[color:var(--nx-muted)]">{{ $p->category?->name ?? '–' }}</x-nx-table-cell>
                            <x-nx-table-cell class="text-xs text-[color:var(--nx-muted)]">{{ $p->variants->pluck('name')->join(', ') ?: '–' }}</x-nx-table-cell>
                            <x-nx-table-cell align="right" class="whitespace-nowrap tabular-nums">{{ $eur($p->price_cents) }}</x-nx-table-cell>
                            <x-nx-table-cell align="right" class="whitespace-nowrap tabular-nums text-[color:var(--nx-muted)]">{{ rtrim(rtrim(number_format((float) $p->tax_rate, 2, ',', ''), '0'), ',') }} %</x-nx-table-cell>
                            <x-nx-table-cell class="text-xs text-[color:var(--nx-muted)]">{{ $p->allergens->pluck('code')->merge($p->additives->pluck('code'))->join(', ') ?: '–' }}</x-nx-table-cell>
                        </x-nx-table-row>
                    @empty
                        <tr><td colspan="6"><x-nx-empty icon="heroicon-o-squares-2x2">Noch keine Artikel.</x-nx-empty></td></tr>
                    @endforelse
                </x-nx-table-body>
            </x-nx-table>
        </x-nx-card>
    </div>
    </x-ui-page-container>

    <x-nx-modal size="lg" wire:model="showForm">
        <x-slot name="header">
            <h3 class="m-0 text-base font-semibold text-[color:var(--nx-text)]">{{ $editId ? 'Artikel bearbeiten' : 'Neuer Artikel' }}</h3>
        </x-slot>

        @if ($showForm)
        <form wire:submit="save" id="ws-product-form" class="space-y-3">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-nx-input-text name="form.name" label="Name" wire:model="form.name" required />
                <div>
                    <x-nx-input-text name="form.category" label="Kategorie" wire:model="form.category" list="ws-categories" hint="neu = wird angelegt" />
                    <datalist id="ws-categories">
                        @foreach ($this->categories as $c)<option value="{{ $c->name }}"></option>@endforeach
                    </datalist>
                </div>
                <x-nx-input-text name="form.size_label" label="Größe" wire:model="form.size_label" placeholder="z. B. 0,75 l oder 1 Portion" />
                <x-nx-input-text name="form.sku" label="Artikelnummer (optional)" wire:model="form.sku" />
                <x-nx-input-text name="form.price" label="Preis brutto in € (inkl. Pfand)" wire:model="form.price" placeholder="3,50" required />
                <x-nx-input-select name="form.tax_rate" label="MwSt" wire:model="form.tax_rate"
                    :options="collect(config('webshop.tax_rates', [7, 19]))->map(fn ($r) => ['value' => (string) (0 + $r), 'label' => (0 + $r) . ' %'])->all()" />
            </div>

            <x-nx-input-textarea name="form.description" label="Beschreibung (optional)" rows="2" wire:model="form.description" />

            <x-nx-input-textarea name="variantsText" label="Sorten (optional)" rows="3" wire:model="variantsText"
                placeholder="Falafel&#10;Hähnchen; 7,50" hint="eine je Zeile, mit „; Preis“ wenn abweichend, „; aus“ zum Abschalten" />

            <div class="flex flex-wrap gap-4">
                <x-nx-input-checkbox name="form.is_vegetarian" label="vegetarisch" wire:model="form.is_vegetarian" />
                <x-nx-input-checkbox name="form.is_vegan" label="vegan" wire:model="form.is_vegan" />
                <x-nx-input-checkbox name="form.is_active" label="aktiv" wire:model="form.is_active" />
            </div>

            @foreach (['allergens' => [$this->allergenList, 'Allergene'], 'additives' => [$this->additiveList, 'Zusatzstoffe']] as $feld => [$liste, $titel])
                @if ($liste->isNotEmpty())
                    <div>
                        <div class="mb-1 text-xs font-medium text-[color:var(--nx-text)]">{{ $titel }}</div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1">
                            @foreach ($liste as $l)
                                <label class="inline-flex items-center gap-2 text-sm text-[color:var(--nx-text)] cursor-pointer" wire:key="{{ $feld }}-{{ $l->code }}">
                                    <input type="checkbox" value="{{ $l->code }}" wire:model="{{ $feld }}" class="h-4 w-4 rounded-[4px] accent-[var(--nx-accent)]" />
                                    <span><span class="font-semibold">{{ $l->code }}</span> {{ $l->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach

            @error('product')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
        </form>
        @endif

        <x-slot name="footer">
            <div class="flex w-full items-center gap-2">
                @if ($editId)
                    <x-nx-button variant="danger" wire:click="delete" wire:confirm="Artikel löschen? Bestehende Bestellungen behalten ihre Positionen.">Löschen</x-nx-button>
                @endif
                <x-nx-button variant="ghost" class="ml-auto" wire:click="$set('showForm', false)">Abbrechen</x-nx-button>
                <x-nx-button variant="primary" type="submit" form="ws-product-form" wire:loading.attr="disabled">Speichern</x-nx-button>
            </div>
        </x-slot>
    </x-nx-modal>
</x-ui-page>
