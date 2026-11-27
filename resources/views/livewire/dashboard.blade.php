<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Webshop" icon="heroicon-o-shopping-bag" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Aktionen'],
        ]" />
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
</x-ui-page>
