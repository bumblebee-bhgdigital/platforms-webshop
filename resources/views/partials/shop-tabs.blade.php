{{-- Reiter einer Aktion: drei Ansichten des Betriebs – wie Buchungen, Küche,
     Laufzettel eines Termins in PausePlus. Die Einrichtung ist getrennt
     (Verwaltung → Aktionen), wie dort „Termine“.
     Links statt Livewire-Umschalter, damit jeder Reiter eine eigene Adresse
     hat (Lesezeichen, "in neuem Tab öffnen"). Erwartet: $shop, $active. --}}
@php
    $tabs = [
        'bestellungen' => ['Bestellungen', 'heroicon-o-receipt-percent', route('webshop.shops.orders', $shop->id)],
        'produktion'   => ['Produktion', 'heroicon-o-fire', route('webshop.shops.orders', ['shop' => $shop->id, 'ansicht' => 'produktion'])],
        'lieferliste'  => ['Lieferliste', 'heroicon-o-truck', route('webshop.shops.orders', ['shop' => $shop->id, 'ansicht' => 'lieferliste'])],
    ];
@endphp
<x-nx-tabs class="ws-no-print mb-0">
    @foreach ($tabs as $key => [$label, $icon, $href])
        <a href="{{ $href }}" wire:navigate @if ($active === $key) aria-current="page" @endif
            class="flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium transition-colors
                {{ $active === $key ? 'border-[color:var(--nx-accent)] text-[color:var(--nx-text)]' : 'border-transparent text-[color:var(--nx-muted)] hover:text-[color:var(--nx-text)]' }}">
            @svg($icon, 'w-4 h-4')
            <span>{{ $label }}</span>
        </a>
    @endforeach
</x-nx-tabs>
