@php
    $eur = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
@endphp

<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Umsatz" icon="heroicon-o-banknotes" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Umsatz'],
        ]" />
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="space-y-5">

    {{-- Zeitraum --}}
    @include('webshop::partials.zeitraum-leiste', [
            'presets' => \Platform\Webshop\Livewire\Finance::presets(),
            'aktiv'   => $activePreset,
        ])

    {{-- Kennzahlen. „Umsatz“ sind bezahlte, nicht stornierte Bestellungen nach
         dem Tag der Zahlung; Offenes und Erstattetes steht daneben, damit
         nichts verschwunden aussieht. --}}
    <x-nx-stat-grid>
        <x-nx-stat label="Umsatz im Zeitraum" :value="$eur($this->totals->revenue)" />
        <x-nx-stat label="Bezahlte Bestellungen" :value="(string) $this->totals->orders" />
        <x-nx-stat label="Ø pro Bestellung" :value="$eur($this->totals->average)" />
        <x-nx-stat label="Zahlung offen"
            :value="$eur($this->totals->pending)"
            :hint="$this->totals->pending_orders . ' ' . ($this->totals->pending_orders === 1 ? 'Bestellung' : 'Bestellungen')" />
        {{-- Nur zeigen, wenn es etwas zu zeigen gibt. --}}
        @if ($this->totals->refunded > 0)
            <x-nx-stat label="Erstattet (Stornos)" :value="$eur($this->totals->refunded)" />
        @endif
        <x-nx-stat label="Stärkster Monat" :value="$this->totals->best_month ? \Illuminate\Support\Carbon::parse($this->totals->best_month . '-01')->locale('de')->isoFormat('MMM Y') : '–'" />
    </x-nx-stat-grid>

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        {{-- Umsatz nach Monaten --}}
        <x-nx-card flush class="lg:col-span-2">
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-chart-bar', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Umsatz nach Monaten</h2>
            </div>
            <div class="p-4">
                @if ($this->monthlyRevenue->isEmpty() || $this->totals->revenue == 0)
                    <x-nx-empty icon="heroicon-o-chart-bar">Kein Umsatz im gewählten Zeitraum</x-nx-empty>
                @else
                    <div class="space-y-2">
                        @foreach ($this->monthlyRevenue as $ym => $month)
                            @php
                                $pct = $this->totals->max_month > 0 ? ($month->revenue / $this->totals->max_month) * 100 : 0;
                            @endphp
                            <div wire:key="month-{{ $ym }}" class="flex items-center gap-3">
                                <span class="w-20 shrink-0 text-xs text-[color:var(--nx-muted)]">
                                    {{ \Illuminate\Support\Carbon::parse($ym . '-01')->locale('de')->isoFormat('MMM YY') }}
                                </span>
                                <div class="h-4 flex-1 overflow-hidden rounded-full bg-[color:var(--nx-active)]">
                                    <div class="h-full rounded-full bg-[color:var(--nx-accent)] transition-all"
                                        style="width: {{ max($month->revenue > 0 ? 2 : 0, $pct) }}%"></div>
                                </div>
                                <span class="w-28 shrink-0 whitespace-nowrap text-right text-xs font-semibold tabular-nums text-[color:var(--nx-text)]">
                                    {{ $eur($month->revenue) }}
                                </span>
                                <span class="w-16 shrink-0 text-right text-[11px] tabular-nums text-[color:var(--nx-faint)]">
                                    {{ $month->orders }} Best.
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </x-nx-card>

        {{-- MwSt-Aufschlüsselung --}}
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-receipt-percent', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Umsatz je MwSt-Satz</h2>
            </div>
            <div>
                @forelse ($this->taxBreakdown as $tax)
                    <div class="border-b border-[color:var(--nx-line)] px-4 py-2.5 text-sm last:border-0">
                        <div class="flex items-center justify-between">
                            <span class="text-[color:var(--nx-muted)]">{{ rtrim(rtrim(number_format($tax->tax_rate, 2, ',', ''), '0'), ',') }} % MwSt.</span>
                            <span class="whitespace-nowrap font-semibold tabular-nums text-[color:var(--nx-text)]">{{ $eur($tax->gross) }}</span>
                        </div>
                        <div class="mt-0.5 flex items-center justify-between text-[11px] tabular-nums text-[color:var(--nx-faint)]">
                            <span>Netto {{ $eur($tax->net) }}</span>
                            <span>MwSt {{ $eur($tax->vat) }}</span>
                        </div>
                    </div>
                @empty
                    <x-nx-empty icon="heroicon-o-receipt-percent">Keine Daten</x-nx-empty>
                @endforelse
            </div>
        </x-nx-card>
    </div>

    {{-- Umsatz nach Aktionen --}}
    <x-nx-card flush>
        <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
            @svg('heroicon-o-calendar-days', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Umsatz nach Aktionen</h2>
            <span class="ml-auto text-xs tabular-nums text-[color:var(--nx-faint)]">{{ $this->shopRevenue->count() }}</span>
        </div>
        <x-nx-table>
            <x-nx-table-header>
                <x-nx-table-header-cell compact>Aktion</x-nx-table-header-cell>
                <x-nx-table-header-cell compact>Erster Tag</x-nx-table-header-cell>
                <x-nx-table-header-cell compact align="center">Bestellungen</x-nx-table-header-cell>
                <x-nx-table-header-cell compact align="right">Ø / Bestellung</x-nx-table-header-cell>
                <x-nx-table-header-cell compact align="right">Umsatz</x-nx-table-header-cell>
                <x-nx-table-header-cell compact><span class="sr-only">Aktion</span></x-nx-table-header-cell>
            </x-nx-table-header>
            <x-nx-table-body>
                @forelse ($this->shopRevenue as $row)
                    <x-nx-table-row compact wire:key="shop-rev-{{ $row->shop_id }}" class="group">
                        <x-nx-table-cell compact>
                            <span class="font-medium text-[color:var(--nx-text)]">{{ $row->name }}</span>
                        </x-nx-table-cell>
                        <x-nx-table-cell compact class="tabular-nums text-[color:var(--nx-muted)]">{{ $row->first_day ? \Illuminate\Support\Carbon::parse($row->first_day)->format('d.m.Y') : '–' }}</x-nx-table-cell>
                        <x-nx-table-cell compact align="center" class="tabular-nums text-[color:var(--nx-muted)]">{{ $row->orders }}</x-nx-table-cell>
                        <x-nx-table-cell compact align="right" class="tabular-nums text-[color:var(--nx-muted)]">
                            {{ $eur($row->orders > 0 ? intdiv($row->revenue, $row->orders) : 0) }}
                        </x-nx-table-cell>
                        <x-nx-table-cell compact align="right">
                            <span class="whitespace-nowrap font-semibold tabular-nums text-[color:var(--nx-text)]">{{ $eur($row->revenue) }}</span>
                        </x-nx-table-cell>
                        <x-nx-table-cell compact align="right">
                            <span class="opacity-0 transition-opacity group-hover:opacity-100 focus-within:opacity-100">
                                <x-nx-button icon variant="ghost" :href="route('webshop.shops.orders', $row->shop_id)" wire:navigate title="Bestellungen">
                                    @svg('heroicon-o-shopping-bag', 'w-4 h-4')
                                </x-nx-button>
                            </span>
                        </x-nx-table-cell>
                    </x-nx-table-row>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-nx-empty icon="heroicon-o-inbox">Keine Umsätze im gewählten Zeitraum</x-nx-empty>
                        </td>
                    </tr>
                @endforelse
            </x-nx-table-body>
        </x-nx-table>
    </x-nx-card>

    <p class="m-0 text-[11px] text-[color:var(--nx-faint)]">
        Umsatz = bezahlte, nicht stornierte Bestellungen nach dem Tag der Zahlung, abzüglich Teilerstattungen. Die MwSt-Aufteilung rechnet aus den Positionen, ohne Teilerstattungen.
    </p>

    </div>
    </x-ui-page-container>
</x-ui-page>
