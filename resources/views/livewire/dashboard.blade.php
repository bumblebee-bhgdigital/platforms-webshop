<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Webshop" icon="heroicon-o-shopping-bag" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Aktionen'],
        ]">
            <x-nx-button href="{{ route('webshop.products') }}" wire:navigate>
                @svg('heroicon-o-squares-2x2', 'w-4 h-4')<span>Artikel</span>
            </x-nx-button>
            <x-nx-button href="{{ route('webshop.settings') }}" wire:navigate>
                @svg('heroicon-o-cog-6-tooth', 'w-4 h-4')<span>Einstellungen</span>
            </x-nx-button>
            <x-nx-button variant="primary" wire:click="$set('showCreate', true)">
                @svg('heroicon-o-plus', 'w-4 h-4')<span>Neue Aktion</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-shopping-bag', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-muted)]">Aktionen</h2>
            </div>
            <div>
                @forelse ($this->shops as $shop)
                    <a wire:key="shop-{{ $shop->id }}" href="{{ route('webshop.shops.orders', $shop->id) }}" wire:navigate
                        class="flex items-center justify-between gap-3 border-b border-[color:var(--nx-line)] px-4 py-2.5 last:border-0 hover:bg-[color:var(--nx-hover)]">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="truncate text-sm font-medium text-[color:var(--nx-text)]">{{ $shop->name }}</span>
                                <x-nx-badge>{{ $shop->status->label() }}</x-nx-badge>
                            </div>
                            <div class="text-xs text-[color:var(--nx-muted)]">
                                {{ $shop->first_day->format('d.m.Y') }}@if ($shop->isMultiDay()) – {{ $shop->last_day->format('d.m.Y') }}@endif
                                · Bestellschluss {{ $shop->orderDeadline()->format('d.m.Y H:i') }} Uhr
                            </div>
                        </div>
                        <div class="text-xs text-[color:var(--nx-muted)]" style="white-space: nowrap">
                            {{ $shop->confirmed_orders_count }} bezahlt · {{ $shop->slots_count }} Lieferzeiten · {{ $shop->products_count }} Produkte · {{ $shop->stands_count }} Stände
                        </div>
                    </a>
                @empty
                    <div class="px-4 py-6 text-sm text-[color:var(--nx-muted)]">Noch keine Aktion angelegt.</div>
                @endforelse
            </div>
        </x-nx-card>
    </x-ui-page-container>

    <x-nx-modal size="sm" wire:model="showCreate">
        <x-slot name="header">
            <h3 class="m-0 text-base font-semibold text-[color:var(--nx-text)]">Neue Aktion</h3>
        </x-slot>
        <form wire:submit="create" id="ws-create-shop" class="space-y-3">
            <x-nx-input-text name="newName" label="Name" wire:model="newName" placeholder="z. B. HERA 2027" required />
            <div class="grid grid-cols-2 gap-3">
                <x-nx-input-date name="newFirstDay" label="Erster Tag" wire:model="newFirstDay" required />
                <x-nx-input-date name="newLastDay" label="Letzter Tag" wire:model="newLastDay" hint="leer = eintägig" />
            </div>
            <x-nx-input-datetime name="newDeadline" label="Bestellschluss" wire:model="newDeadline" required />
            <p class="m-0 text-xs text-[color:var(--nx-muted)]">Die Aktion startet als Entwurf. Lieferzeiten, Sortiment und Codes kommen danach in der Einrichtung.</p>
            @error('create')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
        </form>
        <x-slot name="footer">
            <div class="flex w-full justify-end gap-2">
                <x-nx-button variant="ghost" wire:click="$set('showCreate', false)">Abbrechen</x-nx-button>
                <x-nx-button variant="primary" type="submit" form="ws-create-shop" wire:loading.attr="disabled">Anlegen</x-nx-button>
            </div>
        </x-slot>
    </x-nx-modal>
</x-ui-page>
