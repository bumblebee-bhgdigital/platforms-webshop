<div>
    <div x-show="!collapsed" class="p-3 text-sm italic text-[color:var(--nx-muted)] uppercase border-b border-[color:var(--nx-line)] mb-2">
        Webshop
    </div>

    {{-- Expanded --}}
    <div x-show="!collapsed">
    <x-ui-sidebar-list label="Übersicht">
        <x-ui-sidebar-item :href="route('webshop.dashboard')">
            @svg('heroicon-o-home', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <span class="ml-2 text-sm">Dashboard</span>
        </x-ui-sidebar-item>
        <x-ui-sidebar-item :href="route('webshop.operations')">
            @svg('heroicon-o-shopping-bag', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <span class="ml-2 text-sm">Bestellungen</span>
            @if ($this->operationsCount > 0)
                <span class="ml-auto inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-[color:var(--nx-accent-soft)] px-1 text-[10px] font-semibold text-[color:var(--nx-muted)]"
                      title="{{ $this->operationsCount }} kommende Aktionen mit Bestellungen">{{ $this->badge($this->operationsCount) }}</span>
            @endif
        </x-ui-sidebar-item>
    </x-ui-sidebar-list>

    <x-ui-sidebar-list label="Verwaltung">
        <x-ui-sidebar-item :href="route('webshop.shops.index')">
            @svg('heroicon-o-calendar-days', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <span class="ml-2 text-sm">Aktionen</span>
            @if ($this->aktionenCount > 0)
                <span class="ml-auto inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-[color:var(--nx-accent-soft)] px-1 text-[10px] font-semibold text-[color:var(--nx-muted)]"
                      title="{{ $this->aktionenCount }} laufend oder geplant">{{ $this->badge($this->aktionenCount) }}</span>
            @endif
        </x-ui-sidebar-item>
        <x-ui-sidebar-item :href="route('webshop.products')">
            @svg('heroicon-o-squares-2x2', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <span class="ml-2 text-sm">Artikel</span>
        </x-ui-sidebar-item>
    </x-ui-sidebar-list>

    <x-ui-sidebar-list label="Finanzen">
        <x-ui-sidebar-item :href="route('webshop.finance')">
            @svg('heroicon-o-banknotes', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <span class="ml-2 text-sm">Umsatz</span>
        </x-ui-sidebar-item>
    </x-ui-sidebar-list>

    <x-ui-sidebar-list label="Einstellungen">
        <x-ui-sidebar-item :href="route('webshop.settings')">
            @svg('heroicon-o-cog-6-tooth', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <span class="ml-2 text-sm">Einstellungen</span>
        </x-ui-sidebar-item>
    </x-ui-sidebar-list>

    <x-ui-sidebar-list label="Hilfe">
        <x-ui-sidebar-item type="button" @click="$dispatch('open-help', { module: 'webshop' })">
            @svg('heroicon-o-question-mark-circle', 'w-4 h-4 text-[color:var(--nx-muted)]')
            <span class="ml-2 text-sm">So funktioniert der Webshop</span>
        </x-ui-sidebar-item>
    </x-ui-sidebar-list>
    </div>

    {{-- Collapsed: Icons-only --}}
    <div x-show="collapsed" class="px-2 py-2 border-b border-[color:var(--nx-line)]">
        <div class="flex flex-col gap-2">
            <a href="{{ route('webshop.dashboard') }}" wire:navigate class="flex items-center justify-center p-2 rounded-md text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]" title="Dashboard">
                @svg('heroicon-o-home', 'w-5 h-5')
            </a>
            <a href="{{ route('webshop.operations') }}" wire:navigate class="relative flex items-center justify-center p-2 rounded-md text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]" title="Bestellungen">
                @svg('heroicon-o-shopping-bag', 'w-5 h-5')
                @if ($this->operationsCount > 0)
                    <span class="absolute right-1 top-1 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[color:var(--nx-accent)] px-1 text-[9px] font-semibold text-white">{{ $this->badge($this->operationsCount) }}</span>
                @endif
            </a>
            <a href="{{ route('webshop.shops.index') }}" wire:navigate class="relative flex items-center justify-center p-2 rounded-md text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]" title="Aktionen">
                @svg('heroicon-o-calendar-days', 'w-5 h-5')
                @if ($this->aktionenCount > 0)
                    <span class="absolute right-1 top-1 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full bg-[color:var(--nx-accent)] px-1 text-[9px] font-semibold text-white">{{ $this->badge($this->aktionenCount) }}</span>
                @endif
            </a>
            <a href="{{ route('webshop.finance') }}" wire:navigate class="flex items-center justify-center p-2 rounded-md text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]" title="Umsatz">
                @svg('heroicon-o-banknotes', 'w-5 h-5')
            </a>
            <a href="{{ route('webshop.products') }}" wire:navigate class="flex items-center justify-center p-2 rounded-md text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]" title="Artikel">
                @svg('heroicon-o-squares-2x2', 'w-5 h-5')
            </a>
            <a href="{{ route('webshop.settings') }}" wire:navigate class="flex items-center justify-center p-2 rounded-md text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]" title="Einstellungen">
                @svg('heroicon-o-cog-6-tooth', 'w-5 h-5')
            </a>
            <button type="button" @click="$dispatch('open-help', { module: 'webshop' })" class="flex items-center justify-center p-2 rounded-md text-[color:var(--nx-muted)] hover:bg-[color:var(--nx-hover)]" title="Hilfe">
                @svg('heroicon-o-question-mark-circle', 'w-5 h-5')
            </button>
        </div>
    </div>
</div>
