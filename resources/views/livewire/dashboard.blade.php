@php
    $eur = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
    $orderBadge = fn ($s) => match ($s) {
        \Platform\Webshop\Enums\OrderStatus::Confirmed => 'success',
        \Platform\Webshop\Enums\OrderStatus::Pending   => 'warning',
        default                                         => 'danger',
    };
@endphp

{{-- Aufbau wie das PausePlus-Dashboard: Kennzahlen, darunter zwei gleich
     hohe Karten. Gleiche Bausteine, damit beide Module gleich aussehen. --}}
<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Webshop" icon="heroicon-o-home" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Dashboard'],
        ]">
            <x-nx-button variant="primary" :href="route('webshop.shops.index', ['neu' => 1])" wire:navigate>
                @svg('heroicon-o-plus', 'w-4 h-4')
                <span>Aktion anlegen</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="space-y-6">

    <x-nx-stat-grid>
        <x-nx-stat label="Offene Aktionen" :value="(string) $this->stats->open_shops"
            :hint="$this->stats->next_deadline
                ? 'nächster Bestellschluss ' . $this->stats->next_deadline->locale('de')->isoFormat('D. MMM, HH:mm') . ' Uhr'
                : 'gerade nichts bestellbar'"
            icon="heroicon-o-calendar-days" accent="var(--nx-accent)" :href="route('webshop.shops.index')" wire:navigate />
        {{-- Offene Zahlungen nur dann laut, wenn es welche gibt. --}}
        <x-nx-stat label="Neue Bestellungen" :value="(string) $this->stats->week_orders"
            :hint="$this->stats->pending_orders > 0
                ? 'letzte 7 Tage · ' . $this->stats->pending_orders . ' Zahlung' . ($this->stats->pending_orders === 1 ? '' : 'en') . ' offen'
                : 'bezahlt, letzte 7 Tage'"
            icon="heroicon-o-shopping-bag"
            :accent="$this->stats->pending_orders > 0 ? 'var(--nx-warning)' : 'var(--nx-muted)'" />
        <x-nx-stat label="Umsatz im Monat" :value="$eur($this->stats->month_revenue)" :hint="now()->locale('de')->isoFormat('MMMM Y')"
            icon="heroicon-o-banknotes" accent="var(--nx-success)" :href="route('webshop.finance')" wire:navigate />
        <x-nx-stat label="Verfügbare Artikel" :value="$this->stats->active_items . ' / ' . $this->stats->total_items"
            icon="heroicon-o-squares-2x2" accent="var(--nx-info)" :href="route('webshop.products')" wire:navigate />
    </x-nx-stat-grid>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        {{-- Laufende Aktionen --}}
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-calendar-days', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-muted)]">Laufende Aktionen</h2>
                <a href="{{ route('webshop.operations', ['zeit' => 'all']) }}" wire:navigate class="ml-auto text-xs text-[color:var(--nx-muted)] transition-colors hover:text-[color:var(--nx-text)]">Alle</a>
            </div>
            <div>
                @forelse ($this->shops as $shop)
                    <a href="{{ route('webshop.shops.orders', $shop->id) }}" wire:navigate wire:key="dash-shop-{{ $shop->id }}"
                        class="flex items-center justify-between gap-3 border-b border-[color:var(--nx-line)] px-4 py-2.5 transition-colors last:border-0 hover:bg-[color:var(--nx-hover)]">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="truncate text-sm font-medium text-[color:var(--nx-text)]">{{ $shop->name }}</span>
                                {{-- Veröffentlicht ist der Normalfall und bleibt ohne Marke. --}}
                                @if ($shop->status !== \Platform\Webshop\Enums\ShopStatus::Open)
                                    <x-nx-badge>{{ $shop->status->label() }}</x-nx-badge>
                                @endif
                            </div>
                            <p class="m-0 mt-0.5 text-xs text-[color:var(--nx-muted)]">
                                {{ $shop->first_day->locale('de')->isoFormat('dd, D. MMM') }}@if ($shop->isMultiDay()) – {{ $shop->last_day->locale('de')->isoFormat('dd, D. MMM') }}@endif
                                · {{ $shop->paid_count }} {{ $shop->paid_count === 1 ? 'Bestellung' : 'Bestellungen' }}
                            </p>
                        </div>
                        <div class="shrink-0 whitespace-nowrap text-right" style="line-height:1rem">
                            @if ($shop->paid_sum)
                                <span class="block text-xs font-semibold tabular-nums text-[color:var(--nx-text)]">{{ $eur((int) $shop->paid_sum) }}</span>
                            @endif
                            <span class="block text-[11px] tabular-nums text-[color:var(--nx-faint)]">Schluss {{ $shop->orderDeadline()->format('d.m. H:i') }}</span>
                        </div>
                    </a>
                @empty
                    <x-nx-empty icon="heroicon-o-calendar-days">
                        Keine laufenden Aktionen
                        <x-slot name="action">
                            <a href="{{ route('webshop.shops.index', ['neu' => 1]) }}" wire:navigate class="text-xs text-[color:var(--nx-text)] hover:underline">Aktion anlegen</a>
                        </x-slot>
                    </x-nx-empty>
                @endforelse
            </div>
        </x-nx-card>

        {{-- Neueste Bestellungen --}}
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-shopping-bag', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-muted)]">Neueste Bestellungen</h2>
            </div>
            <div>
                @forelse ($this->recentOrders as $o)
                    <a href="{{ route('webshop.shops.orders', ['shop' => $o->shop_id, 'status' => '', 'bestellung' => $o->id]) }}" wire:navigate wire:key="dash-order-{{ $o->id }}"
                        class="flex items-center justify-between gap-3 border-b border-[color:var(--nx-line)] px-4 py-2.5 transition-colors last:border-0 hover:bg-[color:var(--nx-hover)]">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="truncate text-sm font-medium text-[color:var(--nx-text)]">{{ $o->company ?: $o->contact_name }}</span>
                                <x-nx-badge :variant="$orderBadge($o->status)">{{ $o->status->label() }}</x-nx-badge>
                            </div>
                            <p class="m-0 mt-0.5 text-xs text-[color:var(--nx-muted)]">
                                {{ $o->number }}
                                @if ($o->shop) · {{ $o->shop->name }} @endif
                                @if ($o->stand_number) · Stand {{ $o->stand_number }} @endif
                            </p>
                        </div>
                        <div class="shrink-0 whitespace-nowrap text-right" style="line-height:1rem">
                            <span class="block text-xs font-semibold tabular-nums text-[color:var(--nx-text)]">{{ $eur($o->total_cents) }}</span>
                            <span class="block text-[11px] tabular-nums text-[color:var(--nx-faint)]">{{ $o->created_at->format('d.m.') }} · {{ $o->created_at->format('H:i') }} Uhr</span>
                        </div>
                    </a>
                @empty
                    <x-nx-empty icon="heroicon-o-inbox">Noch keine Bestellungen</x-nx-empty>
                @endforelse
            </div>
        </x-nx-card>
    </div>

    </div>
    </x-ui-page-container>
</x-ui-page>
