{{-- Wie „Veranstaltungen“ in PausePlus: die operative Liste. --}}
<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Bestellungen" icon="heroicon-o-shopping-bag" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Bestellungen'],
        ]" />
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="space-y-5">

        {{-- Zeitfilter (rahmenlos) --}}
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-xs">
            <div class="flex items-center gap-1">
                <span class="mr-1 text-[10px] font-semibold uppercase tracking-wider text-[color:var(--nx-faint)]">Zeit</span>
                @foreach (['upcoming' => 'Kommend', 'past' => 'Vergangen', 'all' => 'Alle'] as $val => $label)
                    <button type="button" wire:click="$set('timeFilter', '{{ $val }}')"
                        class="rounded-full px-2.5 py-1 transition-colors {{ $timeFilter === $val ? 'bg-[color:var(--nx-active)] font-medium text-[color:var(--nx-text)]' : 'text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]' }}">{{ $label }}</button>
                @endforeach
            </div>
            <span class="ml-auto tabular-nums text-[color:var(--nx-faint)]">{{ $this->shops->count() }} mit Bestellungen</span>
        </div>

        @if ($this->shops->isEmpty())
            <x-nx-card>
                <x-nx-empty icon="heroicon-o-shopping-bag">
                    <span class="text-sm font-medium text-[color:var(--nx-text)]">Keine Aktion mit Bestellungen</span>
                    <span class="mt-1 block">Sobald für eine Aktion bestellt wird, erscheint sie hier – mit Bestellungen, Produktion und Lieferliste.</span>
                </x-nx-empty>
            </x-nx-card>
        @else
            <x-nx-card flush>
                <div>
                    @foreach ($this->shops as $shop)
                        @php $heute = today()->betweenIncluded($shop->first_day, $shop->last_day); @endphp
                        <a href="{{ route('webshop.shops.orders', $shop->id) }}" wire:navigate wire:key="op-shop-{{ $shop->id }}"
                            class="flex items-center justify-between gap-3 border-b border-[color:var(--nx-line)] px-4 py-3 transition-colors last:border-0 hover:bg-[color:var(--nx-hover)]">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-medium text-[color:var(--nx-text)]">{{ $shop->name }}</span>
                                    @if ($heute)
                                        <x-nx-badge variant="success">Heute</x-nx-badge>
                                    @elseif ($shop->last_day->lt(today()))
                                        <x-nx-badge>Vergangen</x-nx-badge>
                                    @endif
                                </div>
                                <p class="m-0 mt-0.5 text-xs text-[color:var(--nx-muted)]">
                                    {{ $shop->first_day->format('d.m.Y') }}@if ($shop->isMultiDay()) – {{ $shop->last_day->format('d.m.Y') }}@endif
                                    @if ($shop->slots->isNotEmpty())
                                        · {{ $shop->slots->map(fn ($s) => substr((string) $s->time_from, 0, 5))->unique()->map(fn ($t) => $t . ' Uhr')->implode(', ') }}
                                    @endif
                                    · <span class="font-medium text-[color:var(--nx-text)]">{{ $shop->paid_count }} {{ $shop->paid_count === 1 ? 'Bestellung' : 'Bestellungen' }}</span>
                                    @if ($shop->pending_count > 0) · {{ $shop->pending_count }} Zahlung{{ $shop->pending_count === 1 ? '' : 'en' }} offen @endif
                                </p>
                            </div>
                            @svg('heroicon-o-chevron-right', 'w-4 h-4 shrink-0 text-[color:var(--nx-faint)]')
                        </a>
                    @endforeach
                </div>
            </x-nx-card>
        @endif

    </div>
    </x-ui-page-container>
</x-ui-page>
