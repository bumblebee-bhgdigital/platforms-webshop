@php
    $shop    = $this->shop;
    $status  = $shop->status;
    $S       = \Platform\Webshop\Enums\ShopStatus::class;
    $orders  = $shop->orders()->count();
    $badge   = match ($status) {
        $S::Open      => 'success',
        $S::Announced => 'info',
        $S::Closed    => 'warning',
        default       => 'neutral',
    };
@endphp

<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar :title="$shop->name" icon="heroicon-o-shopping-bag" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Aktionen', 'href' => route('webshop.shops.index')],
            ['label' => $shop->name, 'href' => route('webshop.shops.orders', $shop->id)],
            ['label' => 'Einrichtung'],
        ]">
            <x-nx-button href="{{ route('webshop.products') }}" wire:navigate>
                @svg('heroicon-o-squares-2x2', 'w-4 h-4')<span>Artikel</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="space-y-5">

        @include('webshop::partials.shop-tabs', ['shop' => $shop, 'active' => 'einrichtung'])

        @if (session('webshop.flash'))
            <x-nx-callout variant="success">{{ session('webshop.flash') }}</x-nx-callout>
        @endif

        {{-- ================= Status ================= --}}
        <x-nx-card>
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-sm font-semibold text-[color:var(--nx-text)]">Status</span>
                <x-nx-badge :variant="$badge">{{ $status->label() }}</x-nx-badge>
                <span class="text-xs text-[color:var(--nx-muted)]">
                    @switch($status)
                        @case($S::Draft) Für Kunden unsichtbar. @break
                        @case($S::Announced) Im Shop zu sehen, aber noch nicht bestellbar. @break
                        @case($S::Open) Bestellbar bis {{ $shop->orderDeadline()->format('d.m.Y H:i') }} Uhr. @break
                        @case($S::Closed) Im Shop zu sehen, nimmt nichts mehr an. @break
                        @default Für Kunden unsichtbar, nur noch zum Nachsehen.
                    @endswitch
                </span>
                <div class="ml-auto flex flex-wrap gap-2">
                    @if ($status === $S::Draft)
                        <x-nx-button wire:click="setStatus('announced')">Ankündigen</x-nx-button>
                    @endif
                    @if (in_array($status, [$S::Draft, $S::Announced, $S::Closed], true))
                        <x-nx-button variant="primary" wire:click="setStatus('open')" wire:loading.attr="disabled">Öffnen</x-nx-button>
                    @endif
                    @if ($status === $S::Open)
                        <x-nx-button wire:click="setStatus('closed')">Schließen</x-nx-button>
                    @endif
                    @if (in_array($status, [$S::Announced, $S::Open, $S::Closed], true))
                        <x-nx-button variant="ghost" wire:click="setStatus('draft')">Zurück auf Entwurf</x-nx-button>
                    @endif
                    @if ($status === $S::Closed)
                        <x-nx-button variant="ghost" wire:click="setStatus('archived')">Archivieren</x-nx-button>
                    @endif
                    @if ($status === $S::Archived)
                        <x-nx-button wire:click="setStatus('closed')">Wiederherstellen</x-nx-button>
                    @endif
                    @if ($status === $S::Draft && $orders === 0)
                        <x-nx-button variant="danger" wire:click="deleteShop" wire:confirm="Aktion „{{ $shop->name }}“ mit Lieferzeiten, Sortiment, Codes und Ständen löschen?">Löschen</x-nx-button>
                    @endif
                </div>
            </div>
            @if ($status !== $S::Open && count($this->openBlockers))
                <p class="mb-0 mt-3 text-xs text-[color:var(--nx-warning)]">Zum Öffnen fehlt noch: {{ implode(', ', $this->openBlockers) }}.</p>
            @endif
            @error('status')<p class="mb-0 mt-3 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
        </x-nx-card>

        {{-- ================= Stammdaten ================= --}}
        <x-nx-card>
            <h2 class="m-0 mb-3 text-sm font-semibold text-[color:var(--nx-text)]">Stammdaten</h2>
            <form wire:submit="saveBasics" class="space-y-3">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-nx-input-text name="form.name" label="Name" wire:model="form.name" required />
                    <x-nx-input-text name="form.slug" label="Kurzname in der Adresse" wire:model="form.slug" hint="nur a–z, 0–9 und Bindestrich" />
                    <x-nx-input-date name="form.first_day" label="Erster Aktionstag" wire:model="form.first_day" />
                    <x-nx-input-date name="form.last_day" label="Letzter Aktionstag" wire:model="form.last_day" hint="gleich dem ersten = eintägig" />
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-nx-input-select name="form.deadline_mode" label="Bestellschluss" wire:model.live="form.deadline_mode"
                        :options="[['value' => 'fixed', 'label' => 'fester Zeitpunkt'], ['value' => 'relative', 'label' => 'Tage vor dem ersten Aktionstag']]" />
                    @if ($form['deadline_mode'] === 'relative')
                        <div class="grid grid-cols-2 gap-3">
                            <x-nx-input-text type="number" name="form.deadline_days_before" label="Tage vorher" wire:model="form.deadline_days_before" />
                            <x-nx-input-text type="time" name="form.deadline_time" label="um" wire:model="form.deadline_time" />
                        </div>
                    @else
                        <x-nx-input-datetime name="form.order_deadline_at" label="Zeitpunkt (gilt bis einschließlich dieser Minute)" wire:model="form.order_deadline_at" />
                    @endif
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-nx-input-select name="form.stand_mode" label="Stand bei der Bestellung" wire:model="form.stand_mode"
                        :options="[['value' => 'list_or_free', 'label' => 'aus der Standliste, sonst Freitext'], ['value' => 'list', 'label' => 'nur aus der Standliste'], ['value' => 'free', 'label' => 'nur Freitext']]" />
                    <x-nx-input-select name="form.cancellation_mode" label="Storno durch Kunden" wire:model="form.cancellation_mode"
                        :options="[['value' => 'none', 'label' => 'nicht möglich'], ['value' => 'until_deadline', 'label' => 'bis zum Bestellschluss']]" />
                </div>
                <x-nx-input-checkbox name="form.requires_stand" label="Stand ist Pflicht" wire:model="form.requires_stand" />

                <x-nx-input-textarea name="form.notice" label="Hinweis oben im Shop (optional)" rows="2" wire:model="form.notice" />
                <x-nx-input-textarea name="form.description" label="Beschreibung (optional)" rows="2" wire:model="form.description" />

                @error('basics')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
                <div class="flex justify-end">
                    <x-nx-button variant="primary" type="submit" wire:loading.attr="disabled">Speichern</x-nx-button>
                </div>
            </form>
        </x-nx-card>

        {{-- ================= Lieferzeiten ================= --}}
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-clock', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-sm font-semibold text-[color:var(--nx-text)]">Lieferzeiten</h2>
                <span class="text-xs text-[color:var(--nx-faint)]">{{ $this->slots->count() }}</span>
            </div>
            <div class="divide-y divide-[color:var(--nx-line)]">
                @forelse ($this->slots as $slot)
                    <div wire:key="slot-{{ $slot->id }}" class="flex items-center gap-3 px-4 py-2">
                        <span class="w-24 shrink-0 text-sm tabular-nums text-[color:var(--nx-muted)]">{{ $slot->date->format('d.m.Y') }}</span>
                        <span class="flex-1 text-sm {{ $slot->is_active ? 'text-[color:var(--nx-text)]' : 'text-[color:var(--nx-faint)] line-through' }}">{{ $slot->displayLabel() }}</span>
                        @if ($slot->capacity)<span class="text-xs text-[color:var(--nx-muted)]">max. {{ $slot->capacity }}</span>@endif
                        <x-nx-button variant="ghost" wire:click="toggleSlot({{ $slot->id }})">{{ $slot->is_active ? 'Abschalten' : 'Einschalten' }}</x-nx-button>
                        <x-nx-button variant="ghost" wire:click="deleteSlot({{ $slot->id }})" wire:confirm="Lieferzeit {{ $slot->displayLabel() }} löschen? Bestehende Bestellungen behalten ihre Lieferzeit.">
                            @svg('heroicon-o-trash', 'w-4 h-4')
                        </x-nx-button>
                    </div>
                @empty
                    <div class="px-4 py-4 text-sm text-[color:var(--nx-muted)]">Noch keine Lieferzeiten.</div>
                @endforelse
            </div>
            <form wire:submit="addSlots" class="space-y-3 border-t border-[color:var(--nx-line)] px-4 py-3">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="min-w-[200px] flex-1">
                        <x-nx-input-text name="newTimes" label="Uhrzeiten" size="sm" wire:model="newTimes" placeholder="12:00, 13:00, 14:00" />
                    </div>
                    <div class="w-28">
                        <x-nx-input-text type="number" name="newCapacity" label="max. Lieferungen" size="sm" wire:model="newCapacity" placeholder="unbegrenzt" />
                    </div>
                    <x-nx-button type="submit">Anlegen</x-nx-button>
                </div>
                @if (count($this->days) > 1)
                    <div class="flex flex-wrap gap-3">
                        <span class="text-xs text-[color:var(--nx-muted)]">An welchen Tagen (keiner = alle):</span>
                        @foreach ($this->days as $tag)
                            {{-- Roh statt x-nx-input-checkbox: Die Komponente setzt value="1" fest. --}}
                            <label class="inline-flex items-center gap-2 text-sm text-[color:var(--nx-text)] cursor-pointer">
                                <input type="checkbox" value="{{ $tag }}" wire:model="newDates" class="h-4 w-4 rounded-[4px] accent-[var(--nx-accent)]" />
                                <span>{{ \Illuminate\Support\Carbon::parse($tag)->format('d.m.') }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif
                @error('slots')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
            </form>
        </x-nx-card>

        {{-- ================= Sortiment ================= --}}
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-squares-2x2', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-sm font-semibold text-[color:var(--nx-text)]">Sortiment</h2>
                <span class="text-xs text-[color:var(--nx-faint)]">{{ collect($assortment)->where('in', true)->count() }} von {{ $this->products->count() }} Artikeln</span>
                <a href="{{ route('webshop.products') }}" wire:navigate class="ml-auto text-xs text-[color:var(--nx-muted)] hover:text-[color:var(--nx-text)]">Artikel pflegen →</a>
            </div>
            @if ($this->products->isEmpty())
                <div class="px-4 py-4 text-sm text-[color:var(--nx-muted)]">Es gibt noch keine Artikel. Zuerst unter „Artikel“ anlegen.</div>
            @else
                <x-nx-table>
                    <x-nx-table-header>
                        <x-nx-table-header-cell>Im Shop</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Artikel</x-nx-table-header-cell>
                        <x-nx-table-header-cell align="right">Preis</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Abweichender Preis</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Höchstmenge</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Aktiv</x-nx-table-header-cell>
                    </x-nx-table-header>
                    <x-nx-table-body>
                        @foreach ($this->products as $p)
                            <tr wire:key="as-{{ $p->id }}" class="border-b border-[color:var(--nx-line)] last:border-0 {{ $p->is_active ? '' : 'opacity-50' }}">
                                <td class="px-3 py-2"><input type="checkbox" wire:model.live="assortment.{{ $p->id }}.in" class="h-4 w-4 rounded-[4px] accent-[var(--nx-accent)]" /></td>
                                <td class="px-3 py-2 text-sm">
                                    <span class="font-medium text-[color:var(--nx-text)]">{{ $p->name }}</span>
                                    @if ($p->size_label)<span class="text-xs text-[color:var(--nx-faint)]"> · {{ $p->size_label }}</span>@endif
                                    <span class="block text-xs text-[color:var(--nx-faint)]">
                                        {{ $p->category?->name ?? 'ohne Kategorie' }}@if ($p->variants->isNotEmpty()) · {{ $p->variants->pluck('name')->join(', ') }}@endif
                                        @unless ($p->is_active) · Artikel ist abgeschaltet @endunless
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2 text-right text-sm tabular-nums text-[color:var(--nx-muted)]">{{ \Platform\Webshop\Support\Money::format($p->price_cents) }}</td>
                                @if ($assortment[$p->id]['in'] ?? false)
                                    <td class="px-3 py-2"><div class="w-24"><x-nx-input-text name="assortment.{{ $p->id }}.price" size="sm" wire:model="assortment.{{ $p->id }}.price" placeholder="wie Artikel" /></div></td>
                                    <td class="px-3 py-2"><div class="w-20"><x-nx-input-text type="number" name="assortment.{{ $p->id }}.max_quantity" size="sm" wire:model="assortment.{{ $p->id }}.max_quantity" placeholder="–" /></div></td>
                                    <td class="px-3 py-2"><input type="checkbox" wire:model="assortment.{{ $p->id }}.is_active" class="h-4 w-4 rounded-[4px] accent-[var(--nx-accent)]" /></td>
                                @else
                                    <td colspan="3"></td>
                                @endif
                            </tr>
                        @endforeach
                    </x-nx-table-body>
                </x-nx-table>
                <div class="flex items-center justify-end gap-3 border-t border-[color:var(--nx-line)] px-4 py-3">
                    @error('assortment')<p class="m-0 mr-auto text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
                    <span class="text-xs text-[color:var(--nx-faint)]">Reihenfolge im Shop wie in dieser Liste. Preise in Euro, z. B. 3,50.</span>
                    <x-nx-button variant="primary" wire:click="saveAssortment" wire:loading.attr="disabled">Sortiment speichern</x-nx-button>
                </div>
            @endif
        </x-nx-card>

        {{-- ================= Zugangscodes ================= --}}
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-key', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-sm font-semibold text-[color:var(--nx-text)]">Zugangscodes</h2>
                <span class="text-xs text-[color:var(--nx-faint)]">{{ $this->codes->count() }}</span>
            </div>
            <div class="divide-y divide-[color:var(--nx-line)]">
                @forelse ($this->codes as $c)
                    <div wire:key="code-{{ $c->id }}" class="flex flex-wrap items-center gap-3 px-4 py-2">
                        <span class="font-mono text-sm font-semibold {{ $c->isUsable() ? 'text-[color:var(--nx-text)]' : 'text-[color:var(--nx-faint)] line-through' }}">{{ $c->code }}</span>
                        <x-nx-badge>{{ $c->isShared() ? 'Sammelcode' : 'Einzelcode' }}</x-nx-badge>
                        <span class="flex-1 text-xs text-[color:var(--nx-muted)]">
                            {{ $c->label }}
                            · {{ $c->used_count }} benutzt{{ $c->max_uses ? ' von ' . $c->max_uses : '' }}
                            @if ($c->revoked_at) · gesperrt @endif
                        </span>
                        <x-nx-button variant="ghost" wire:click="toggleCode({{ $c->id }})">{{ $c->revoked_at ? 'Entsperren' : 'Sperren' }}</x-nx-button>
                        @if ($c->used_count === 0)
                            <x-nx-button variant="ghost" wire:click="deleteCode({{ $c->id }})" wire:confirm="Code {{ $c->code }} löschen?">
                                @svg('heroicon-o-trash', 'w-4 h-4')
                            </x-nx-button>
                        @endif
                    </div>
                @empty
                    <div class="px-4 py-4 text-sm text-[color:var(--nx-muted)]">Noch kein Code. Ohne Code kommt niemand in den Shop.</div>
                @endforelse
            </div>
            <form wire:submit="addCode" class="space-y-2 border-t border-[color:var(--nx-line)] px-4 py-3">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-44">
                        <x-nx-input-text name="newCode" label="Sammelcode" size="sm" wire:model="newCode" placeholder="z. B. HERA2027" />
                    </div>
                    <span class="pb-2 text-xs text-[color:var(--nx-faint)]">oder</span>
                    <div class="w-32">
                        <x-nx-input-text type="number" name="newCodeCount" label="Einzelcodes" size="sm" wire:model="newCodeCount" placeholder="Anzahl" />
                    </div>
                    <div class="min-w-[160px] flex-1">
                        <x-nx-input-text name="newCodeLabel" label="Bezeichnung (intern)" size="sm" wire:model="newCodeLabel" />
                    </div>
                    <x-nx-button type="submit">Anlegen</x-nx-button>
                </div>
                <p class="m-0 text-xs text-[color:var(--nx-faint)]">Ein Sammelcode gilt für alle und beliebig oft. Einzelcodes werden zufällig erzeugt und gelten je einmal.</p>
                @error('codes')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
            </form>
        </x-nx-card>

        {{-- ================= Stände ================= --}}
        <x-nx-card flush>
            <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                @svg('heroicon-o-map-pin', 'w-4 h-4 text-[color:var(--nx-muted)]')
                <h2 class="m-0 text-sm font-semibold text-[color:var(--nx-text)]">Stände</h2>
                <span class="text-xs text-[color:var(--nx-faint)]">{{ $this->stands->where('is_active', true)->count() }} aktiv</span>
            </div>
            @if ($this->stands->isNotEmpty())
                <div class="grid grid-cols-1 divide-y divide-[color:var(--nx-line)] sm:grid-cols-2">
                    @foreach ($this->stands as $st)
                        <div wire:key="stand-{{ $st->id }}" class="flex items-center gap-3 px-4 py-1.5 {{ $st->is_active ? '' : 'opacity-50' }}">
                            <span class="w-14 shrink-0 text-sm font-semibold tabular-nums">{{ $st->number }}</span>
                            <span class="flex-1 truncate text-sm text-[color:var(--nx-muted)]">{{ $st->company ?? '–' }}@if ($st->area) · {{ $st->area }}@endif @unless ($st->is_active) · inaktiv @endunless</span>
                            <x-nx-button variant="ghost" wire:click="deleteStand({{ $st->id }})" wire:confirm="Stand {{ $st->number }} löschen?">
                                @svg('heroicon-o-trash', 'w-4 h-4')
                            </x-nx-button>
                        </div>
                    @endforeach
                </div>
            @endif
            <form wire:submit="importStands" class="space-y-2 border-t border-[color:var(--nx-line)] px-4 py-3">
                <x-nx-input-textarea name="standsText" label="Stände einfügen" rows="4" wire:model="standsText"
                    placeholder="A12; Brautmoden Schmidt&#10;B3; Foto Klick" hint="Eine Zeile je Stand: Nummer; Firma; Bereich (optional). Direkt aus Excel kopiert geht auch." />
                <div class="flex flex-wrap items-center gap-3">
                    <x-nx-input-checkbox name="standsReplace" wire:model="standsReplace" label="Liste ersetzen: Stände, die nicht mehr drinstehen, werden abgeschaltet" />
                    <x-nx-button type="submit" class="ml-auto">Übernehmen</x-nx-button>
                </div>
                @error('stands')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
            </form>
        </x-nx-card>

    </div>
    </x-ui-page-container>
</x-ui-page>
