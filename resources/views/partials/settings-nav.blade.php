{{-- Zweite Leiste der Einstellungen – wie in PausePlus.

     Erwartet:
       $aktiv - Schlüssel des offenen Eintrags
       $modus - 'inline' innerhalb der Einstellungs-Komponente, sonst 'link'

     Innerhalb der Einstellungen ist der Wechsel ein $set, keine Navigation:
     alles steht in einer Komponente mit einem Speichern, ein Seitenwechsel
     verlöre Eingaben. Allergene & Zusatzstoffe ist eine eigene Seite mit
     eigenem Speichern, dorthin geht es immer per Link.

     Eigenes Markup statt x-ui-sidebar-item: das hängt an der Alpine-Variable
     „collapsed“ der Hauptleiste, die es hier nicht gibt. Ein Punkt zeigt, wo
     für Bestellungen noch etwas fehlt. --}}
@php
    $inline     = ($modus ?? 'link') === 'inline';
    $kategorien = \Platform\Webshop\Livewire\Settings::KATEGORIEN;
    $fehlt      = \Platform\Webshop\Livewire\Settings::fehlendeKategorien();

    $speisen = [
        ['key' => 'allergene', 'label' => 'Allergene & Zusatzstoffe', 'icon' => 'heroicon-o-beaker', 'href' => route('webshop.settings.declarations')],
    ];

    $klassen = fn (bool $ist) => 'flex w-full items-center gap-3 rounded-md p-2 text-left text-sm font-medium transition-colors '
        . ($ist
            ? 'bg-[color:var(--nx-active)] font-semibold text-[color:var(--nx-text)]'
            : 'text-[color:var(--nx-text)] hover:bg-[color:var(--nx-hover)]');
    $punkt = '<span class="ml-auto rounded-full" style="width: 8px; height: 8px; background: var(--nx-danger);" title="Hier fehlt noch etwas"></span>';
@endphp

<div class="flex flex-col gap-4 p-3">
    <div class="flex flex-col gap-1">
        <span class="px-1 pb-1 text-xs font-medium tracking-wide text-[color:var(--nx-faint)]">Einstellungen</span>

        @foreach ($kategorien as $key => $k)
            @if ($inline)
                <button type="button" wire:click="$set('tab', '{{ $key }}')" class="{{ $klassen($aktiv === $key) }}">
                    @svg($k['icon'], 'w-4 h-4 shrink-0 text-[color:var(--nx-muted)]')
                    <span>{{ $k['label'] }}</span>
                    @if (in_array($key, $fehlt, true)){!! $punkt !!}@endif
                </button>
            @else
                <a href="{{ route('webshop.settings', ['tab' => $key]) }}" wire:navigate class="{{ $klassen(false) }}">
                    @svg($k['icon'], 'w-4 h-4 shrink-0 text-[color:var(--nx-muted)]')
                    <span>{{ $k['label'] }}</span>
                    @if (in_array($key, $fehlt, true)){!! $punkt !!}@endif
                </a>
            @endif
        @endforeach
    </div>

    <div class="flex flex-col gap-1 border-t border-[color:var(--nx-line)] pt-3">
        <span class="px-1 pb-1 text-xs font-medium tracking-wide text-[color:var(--nx-faint)]">Speisen</span>

        @foreach ($speisen as $s)
            <a href="{{ $s['href'] }}" wire:navigate class="{{ $klassen($aktiv === $s['key']) }}">
                @svg($s['icon'], 'w-4 h-4 shrink-0 text-[color:var(--nx-muted)]')
                <span>{{ $s['label'] }}</span>
            </a>
        @endforeach
    </div>
</div>
