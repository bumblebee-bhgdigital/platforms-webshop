{{-- Kopf und Reiter einer Aktion als EIN Block – wie der Kopf eines Termins
     in PausePlus (event-kopf/event-header). Der Abstand gehört dem Paar,
     nicht der Seite: So springt die Leiste beim Reiterwechsel nicht.

     Der Punkt beantwortet die Frage: Kann gerade bestellt werden? Grün mit
     Puls = ja, grau = nein. Keyframes per <style>, weil animate-ping nicht im
     CSS-Build der Host-Apps steht.

     Erwartet: $shop. Optional: $active – ohne ihn keine Reiter (Einrichtung). --}}
@php
    $kannBestellen = $shop->isOrderable();
    $punkt         = $kannBestellen ? '#2f9e44' : '#868e96';
    $schluss       = $shop->orderDeadline();
    $slots         = $shop->slots()->where('is_active', true)->orderBy('date')->orderBy('time_from')->get();
    $zeiten        = $slots->map(fn ($s) => substr((string) $s->time_from, 0, 5))->unique()->values();
    $heute         = today()->betweenIncluded($shop->first_day, $shop->last_day);
@endphp
@once
    <style>
        .ws-puls {
            position: absolute;
            inset: 0;
            border-radius: 9999px;
            animation: ws-puls 1.8s cubic-bezier(0, 0, .2, 1) infinite;
        }
        @keyframes ws-puls {
            0%   { transform: scale(1);   opacity: .7; }
            75%, 100% { transform: scale(2.4); opacity: 0; }
        }
        @media (prefers-reduced-motion: reduce) {
            .ws-puls { animation: none; opacity: 0; }
        }
    </style>
@endonce
<div class="ws-no-print space-y-6">
    <div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
            <h1 class="m-0 text-2xl font-bold tracking-tight text-[color:var(--nx-text)]">{{ $shop->name }}</h1>
            <span class="inline-flex items-center gap-1.5 text-sm text-[color:var(--nx-muted)]">
                <span class="relative inline-flex h-2 w-2">
                    @if ($kannBestellen)
                        <span class="ws-puls" style="background:{{ $punkt }}"></span>
                    @endif
                    <span class="relative h-2 w-2 rounded-full" style="background:{{ $punkt }}"></span>
                </span>{{ $shop->last_day->lt(today()) && $shop->status !== \Platform\Webshop\Enums\ShopStatus::Draft ? 'Vergangen' : $shop->status->label() }}
            </span>
            @if ($heute)
                <x-nx-badge variant="success">Heute</x-nx-badge>
            @endif
        </div>
        <p class="m-0 mt-1 text-sm text-[color:var(--nx-muted)]">
            {{ $shop->first_day->format('d.m.Y') }}@if ($shop->isMultiDay()) – {{ $shop->last_day->format('d.m.Y') }}@endif
            @if ($zeiten->isNotEmpty()) · {{ $zeiten->map(fn ($t) => $t . ' Uhr')->implode(', ') }} @endif
            · {{ $schluss->isFuture() ? 'Bestellschluss ' : 'Bestellschluss war ' }}{{ $schluss->format('d.m.Y, H:i') }} Uhr
        </p>
    </div>
    @if ($active ?? null)
        @include('webshop::partials.shop-tabs', ['shop' => $shop, 'active' => $active])
    @endif
</div>
