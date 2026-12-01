@php
    $shop  = $this->shop;
    $stats = $this->stats;
    $eur   = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
    $tabs  = [
        'bestellungen' => ['Bestellungen', 'heroicon-o-receipt-percent'],
        'produktion'   => ['Produktion', 'heroicon-o-fire'],
        'lieferliste'  => ['Lieferliste', 'heroicon-o-truck'],
    ];
    $badge = fn ($s) => match ($s) {
        \Platform\Webshop\Enums\OrderStatus::Confirmed => 'success',
        \Platform\Webshop\Enums\OrderStatus::Pending   => 'warning',
        default                                        => 'neutral',
    };
    $slotOptions = array_map(fn ($s) => ['value' => $s['key'], 'label' => $s['title'] . ' (' . $s['orders'] . ')'], $this->slots);
@endphp

<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar :title="$shop->name" icon="heroicon-o-shopping-bag" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Bestellungen', 'href' => route('webshop.operations')],
            ['label' => $shop->name],
        ]">
            @if ($ansicht === 'bestellungen')
                <x-slot name="left">
                    <div class="flex items-center gap-2">
                        <div class="w-44">
                            <x-nx-input-select name="status" size="sm" wire:model.live="status" :nullable="true" nullLabel="Alle Status"
                                :options="[
                                    ['value' => 'confirmed', 'label' => 'Bezahlt'],
                                    ['value' => 'pending', 'label' => 'Zahlung offen'],
                                    ['value' => 'cancelled', 'label' => 'Storniert'],
                                    ['value' => 'rechnung', 'label' => 'Rechnung nötig'],
                                ]" />
                        </div>
                        <div class="w-56">
                            <x-nx-input-text name="search" size="sm" wire:model.live.debounce.300ms="search" placeholder="Firma, Stand, Nummer …" />
                        </div>
                    </div>
                </x-slot>
            @endif
            @if ($ansicht !== 'bestellungen')
                <x-nx-button onclick="window.print()">
                    @svg('heroicon-o-printer', 'w-4 h-4')
                    <span>Drucken</span>
                </x-nx-button>
            @endif
            <x-nx-button wire:click="downloadCsv('{{ $ansicht }}')">
                @svg('heroicon-o-arrow-down-tray', 'w-4 h-4')
                <span>CSV</span>
            </x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
    @include('webshop::partials.print-styles')
    <div id="ws-print" class="space-y-5">

        <div class="ws-print-only mb-4 border-b border-[color:var(--nx-line)] pb-2">
            <h1 class="m-0 text-lg font-bold">{{ $tabs[$ansicht][0] }} · {{ $shop->name }}</h1>
            <p class="m-0 mt-1 text-xs text-[color:var(--nx-muted)]">
                {{ $shop->first_day->format('d.m.Y') }}@if ($shop->isMultiDay()) – {{ $shop->last_day->format('d.m.Y') }}@endif
                · nur bezahlte Bestellungen · gedruckt {{ now()->format('d.m.Y H:i') }}
            </p>
        </div>

        @if (session('webshop.flash'))
            <x-nx-callout variant="success" class="ws-no-print">{{ session('webshop.flash') }}</x-nx-callout>
        @endif

        @include('webshop::partials.shop-kopf', ['shop' => $shop, 'active' => $ansicht])

        {{-- Kennzahlen wie unter den Reitern eines Termins in PausePlus. Der
             Hinweis steht in der Kachel, zu deren Zahl er gehört. --}}
        <x-nx-stat-grid class="ws-no-print">
            <x-nx-stat label="Bestellungen" :value="(string) $stats['confirmed']"
                :hint="$stats['pending'] > 0 ? 'bezahlt · ' . $stats['pending'] . ' Zahlung' . ($stats['pending'] === 1 ? '' : 'en') . ' offen' : 'bezahlt'" />
            <x-nx-stat label="Lieferungen" :value="(string) $stats['deliveries']" hint="an Stände" />
            <x-nx-stat label="Umsatz" :value="$eur($stats['revenue_cents'])" hint="ohne Stornos" />
            <x-nx-stat :label="$stats['slots'] === 1 ? 'Lieferzeit' : 'Lieferzeiten'" :value="(string) $stats['slots']"
                :hint="$stats['needs_invoice'] > 0 ? $stats['needs_invoice'] . ' mit Rechnung nötig' : null" />
        </x-nx-stat-grid>

        @if ($ansicht === 'lieferliste')
            <div class="ws-no-print flex flex-wrap items-end gap-3">
                <div class="w-56">
                    <x-nx-input-select name="lieferzeit" label="Lieferzeit" size="sm" wire:model.live="lieferzeit" :nullable="true" nullLabel="Alle" :options="$slotOptions" />
                </div>
            </div>
        @endif

        {{-- ============ Bestellungen ============ --}}
        {{-- Je Lieferzeit eine Karte, wie die Buchungen je Pause in PausePlus. --}}
        @if ($ansicht === 'bestellungen')
            <div class="space-y-5">
                @forelse ($this->gruppen as $g)
                    <x-nx-card flush wire:key="g-{{ $g['key'] }}">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-[color:var(--nx-line)] px-4 py-3">
                            @svg('heroicon-o-clock', 'w-4 h-4 shrink-0 text-[color:var(--nx-muted)]')
                            <h2 class="m-0 text-sm font-semibold text-[color:var(--nx-text)]">{{ $g['title'] }}</h2>
                            <span class="text-xs tabular-nums text-[color:var(--nx-faint)]">
                                {{ $g['count'] }} {{ $g['count'] === 1 ? 'Bestellung' : 'Bestellungen' }} · {{ $eur($g['sum']) }}
                            </span>
                        </div>

                        @if (count($g['rows']) === 0)
                            <div class="px-4 py-4 text-xs text-[color:var(--nx-faint)]">
                                {{ $status !== '' || trim($search) !== '' ? 'Keine Bestellungen für diese Auswahl.' : 'Noch keine Bestellungen für diese Lieferzeit.' }}
                            </div>
                        @else
                            <x-nx-table>
                                <x-nx-table-header>
                                    <x-nx-table-header-cell compact>Firma / Kontakt</x-nx-table-header-cell>
                                    <x-nx-table-header-cell compact>Stand</x-nx-table-header-cell>
                                    <x-nx-table-header-cell compact align="right">Lieferung</x-nx-table-header-cell>
                                    <x-nx-table-header-cell compact>Status</x-nx-table-header-cell>
                                    <x-nx-table-header-cell compact>Bestellt am</x-nx-table-header-cell>
                                    <x-nx-table-header-cell compact><span class="sr-only">Aktionen</span></x-nx-table-header-cell>
                                </x-nx-table-header>
                                <x-nx-table-body>
                                    @foreach ($g['rows'] as $row)
                                        @php [$o, $d] = [$row['order'], $row['delivery']]; @endphp
                                        {{-- Stornos bleiben stehen, treten aber zurück: Sie zählen nicht mit. --}}
                                        <x-nx-table-row compact wire:key="g-{{ $g['key'] }}-o-{{ $o->id }}"
                                            wire:click="openDetail({{ $o->id }})"
                                            class="group cursor-pointer {{ $o->status === \Platform\Webshop\Enums\OrderStatus::Cancelled ? 'opacity-60' : '' }}">
                                            <x-nx-table-cell compact>
                                                <span class="font-medium text-[color:var(--nx-text)]">{{ $o->company ?: $o->contact_name }}</span>
                                                <span class="block text-xs text-[color:var(--nx-faint)]">{{ $o->company ? $o->contact_name . ' · ' : '' }}{{ $o->email }}</span>
                                            </x-nx-table-cell>
                                            <x-nx-table-cell compact class="whitespace-nowrap text-[color:var(--nx-muted)]">{{ $o->stand_number ?? '–' }}</x-nx-table-cell>
                                            <x-nx-table-cell compact align="right" class="whitespace-nowrap tabular-nums text-[color:var(--nx-text)]">
                                                {{ $d->items->count() }} Pos. · {{ $eur($d->subtotal_cents) }}
                                            </x-nx-table-cell>
                                            <x-nx-table-cell compact class="whitespace-nowrap">
                                                <x-nx-badge :variant="$badge($o->status)">{{ $o->status->label() }}</x-nx-badge>
                                                @if ($o->needs_invoice)<x-nx-badge variant="info">Rechnung</x-nx-badge>@endif
                                            </x-nx-table-cell>
                                            <x-nx-table-cell compact class="whitespace-nowrap text-[color:var(--nx-muted)]">
                                                <span class="tabular-nums">{{ $o->created_at->format('d.m.Y') }}</span>
                                                <span class="block text-xs tabular-nums text-[color:var(--nx-faint)]">{{ $o->created_at->format('H:i') }} Uhr · {{ $o->number }}</span>
                                            </x-nx-table-cell>
                                            <x-nx-table-cell compact align="right">
                                                <div class="flex items-center justify-end gap-0.5 opacity-0 transition-opacity duration-150 group-hover:opacity-100 focus-within:opacity-100">
                                                    @if ($o->status === \Platform\Webshop\Enums\OrderStatus::Confirmed)
                                                        <x-nx-button icon variant="ghost" :href="\Platform\Webshop\Services\OrderMailer::belegLink($o)" target="_blank" @click.stop title="Kaufbeleg">
                                                            @svg('heroicon-o-document-text', 'w-4 h-4')
                                                        </x-nx-button>
                                                    @endif
                                                    <x-nx-button icon variant="ghost" wire:click.stop="openDetail({{ $o->id }})" title="Öffnen">
                                                        @svg('heroicon-o-chevron-right', 'w-4 h-4')
                                                    </x-nx-button>
                                                </div>
                                            </x-nx-table-cell>
                                        </x-nx-table-row>
                                    @endforeach
                                </x-nx-table-body>
                            </x-nx-table>
                        @endif
                    </x-nx-card>
                @empty
                    <x-nx-card>
                        <x-nx-empty icon="heroicon-o-clock">Noch keine Lieferzeiten oder Bestellungen für diese Aktion.</x-nx-empty>
                    </x-nx-card>
                @endforelse
            </div>
        @endif

        {{-- ============ Produktion ============ --}}
        @if ($ansicht === 'produktion')
            @php $prod = $this->production; @endphp
            @if (count($prod['rows']) === 0)
                <x-nx-card><x-nx-empty icon="heroicon-o-inbox">Noch keine bezahlten Bestellungen.</x-nx-empty></x-nx-card>
            @else
                <x-nx-card flush>
                    <x-nx-table>
                        <x-nx-table-header>
                            <x-nx-table-header-cell>Artikel</x-nx-table-header-cell>
                            @foreach ($prod['slots'] as $s)
                                <x-nx-table-header-cell align="right">{{ $s['title'] }}</x-nx-table-header-cell>
                            @endforeach
                            <x-nx-table-header-cell align="right">Gesamt</x-nx-table-header-cell>
                        </x-nx-table-header>
                        <x-nx-table-body>
                            @foreach ($prod['rows'] as $r)
                                <x-nx-table-row wire:key="p-{{ $loop->index }}">
                                    <x-nx-table-cell>
                                        <span class="font-medium text-[color:var(--nx-text)]">{{ $r['name'] }}</span>
                                        @if ($r['size'])<span class="text-xs text-[color:var(--nx-faint)]"> · {{ $r['size'] }}</span>@endif
                                    </x-nx-table-cell>
                                    @foreach ($prod['slots'] as $s)
                                        <x-nx-table-cell align="right" class="tabular-nums {{ isset($r['per_slot'][$s['key']]) ? 'text-[color:var(--nx-text)]' : 'text-[color:var(--nx-faint)]' }}">
                                            {{ $r['per_slot'][$s['key']] ?? '·' }}
                                        </x-nx-table-cell>
                                    @endforeach
                                    <x-nx-table-cell align="right" class="font-bold tabular-nums">{{ $r['total'] }}</x-nx-table-cell>
                                </x-nx-table-row>
                            @endforeach
                        </x-nx-table-body>
                    </x-nx-table>
                </x-nx-card>
            @endif
        @endif

        {{-- ============ Lieferliste ============ --}}
        @if ($ansicht === 'lieferliste')
            @forelse ($this->deliveryList as $gruppe)
                <section class="ws-page-break space-y-2" wire:key="l-{{ $gruppe['slot']['key'] }}">
                    <div class="flex items-baseline gap-3">
                        <h2 class="m-0 text-base font-semibold text-[color:var(--nx-text)]">
                            {{ \Illuminate\Support\Carbon::parse($gruppe['slot']['date'])->format('d.m.Y') }} · {{ $gruppe['slot']['label'] }}
                        </h2>
                        <span class="text-xs text-[color:var(--nx-faint)]">{{ count($gruppe['stops']) }} {{ count($gruppe['stops']) === 1 ? 'Stand' : 'Stände' }}</span>
                    </div>
                    <x-nx-card flush>
                        <div class="divide-y divide-[color:var(--nx-line)]">
                            @foreach ($gruppe['stops'] as $s)
                                <div class="flex gap-4 px-4 py-3" wire:key="l-{{ $gruppe['slot']['key'] }}-{{ $s['number'] }}">
                                    <div class="w-16 shrink-0 text-lg font-bold tabular-nums text-[color:var(--nx-text)]">{{ $s['stand'] ?? '–' }}</div>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-sm font-medium text-[color:var(--nx-text)]">{{ $s['company'] ?: $s['contact'] }}</div>
                                        <div class="text-xs text-[color:var(--nx-muted)]">
                                            {{ $s['number'] }}@if ($s['company']) · {{ $s['contact'] }}@endif @if ($s['phone']) · {{ $s['phone'] }}@endif
                                        </div>
                                        @if ($s['notes'])
                                            <div class="mt-1 text-xs italic text-[color:var(--nx-warning)]">„{{ $s['notes'] }}"</div>
                                        @endif
                                        <ul class="m-0 mt-2 list-none space-y-0.5 p-0">
                                            @foreach ($s['items'] as $i)
                                                <li class="flex items-baseline gap-3 text-sm">
                                                    <span class="w-8 shrink-0 font-bold tabular-nums">{{ $i['quantity'] }}×</span>
                                                    <span>{{ $i['name'] }}@if ($i['size']) <span class="text-xs text-[color:var(--nx-faint)]">({{ $i['size'] }})</span>@endif</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    <div class="ws-print-only h-5 w-5 shrink-0 rounded border border-[color:var(--nx-line-strong)]"></div>
                                </div>
                            @endforeach
                        </div>
                    </x-nx-card>
                </section>
            @empty
                <x-nx-card><x-nx-empty icon="heroicon-o-inbox">Noch keine bezahlten Bestellungen.</x-nx-empty></x-nx-card>
            @endforelse
        @endif

    </div>
    </x-ui-page-container>

    {{-- ============ Detail ============ --}}
    <x-nx-modal size="lg" wire:model="showDetail">
        @if ($o = $this->openOrder)
            <x-slot name="header">
                <div class="flex items-center gap-2">
                    <h3 class="m-0 text-base font-semibold text-[color:var(--nx-text)]">Bestellung {{ $o->number }}</h3>
                    <x-nx-badge :variant="$badge($o->status)">{{ $o->status->label() }}</x-nx-badge>
                </div>
            </x-slot>

            <div class="space-y-4 text-sm">
                <div class="grid grid-cols-1 gap-x-6 gap-y-1 sm:grid-cols-2">
                    <div><span class="text-[color:var(--nx-muted)]">Firma:</span> {{ $o->company ?? '–' }}</div>
                    <div><span class="text-[color:var(--nx-muted)]">Stand:</span> {{ $o->stand_number ?? '–' }}</div>
                    <div><span class="text-[color:var(--nx-muted)]">Kontakt:</span> {{ $o->contact_name }}</div>
                    <div><span class="text-[color:var(--nx-muted)]">Telefon:</span> {{ $o->phone ?? '–' }}</div>
                    <div class="sm:col-span-2"><span class="text-[color:var(--nx-muted)]">E-Mail:</span> {{ $o->email }}</div>
                    @if ($o->hasBillingAddress())
                        <div class="sm:col-span-2"><span class="text-[color:var(--nx-muted)]">Rechnungsanschrift:</span> {{ $o->billing_street }}, {{ $o->billing_zip }} {{ $o->billing_city }}</div>
                    @endif
                    @if ($o->notes)
                        <div class="sm:col-span-2"><span class="text-[color:var(--nx-muted)]">Anmerkung:</span> {{ $o->notes }}</div>
                    @endif
                </div>

                @foreach ($o->deliveries as $d)
                    <div>
                        <div class="mb-1 border-b border-[color:var(--nx-line)] pb-1 font-semibold">Lieferung {{ $d->date->format('d.m.Y') }} · {{ $d->label }}</div>
                        @foreach ($d->items as $i)
                            <div class="flex gap-3">
                                <span class="w-8 shrink-0 tabular-nums">{{ $i->quantity }}×</span>
                                <span class="flex-1">{{ $i->displayName() }}@if ($i->size_label) <span class="text-xs text-[color:var(--nx-faint)]">({{ $i->size_label }})</span>@endif</span>
                                <span class="whitespace-nowrap tabular-nums">{{ $eur($i->line_total_cents) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endforeach

                <div class="flex justify-between border-t-2 border-[color:var(--nx-text)] pt-2 font-bold">
                    <span>Gesamt</span><span class="tabular-nums">{{ $eur($o->total_cents) }}</span>
                </div>

                <div class="space-y-1 text-xs text-[color:var(--nx-muted)]">
                    <div>Bestellt {{ $o->created_at->format('d.m.Y H:i') }}@if ($o->paid_at) · bezahlt {{ $o->paid_at->format('d.m.Y H:i') }}@endif
                        @if ($o->payment) · {{ $o->payment->method ?? $o->payment->provider }} ({{ $o->payment->mode }})@endif</div>
                    <div>Bestätigungsmail: {{ $o->mail_status ?? '–' }}@if ($o->cancel_mail_status) · Storno-Mail: {{ $o->cancel_mail_status }}@endif</div>
                    @if ($o->cancelled_at)
                        <div>Storniert {{ $o->cancelled_at->format('d.m.Y H:i') }}
                            ({{ ['team' => 'Team', 'customer' => 'Kunde', 'payment' => 'Zahlung', 'external' => 'Mollie/Bank'][$o->cancelled_by] ?? '–' }})@if ($o->cancel_reason): {{ $o->cancel_reason }}@endif</div>
                    @endif
                </div>

                @if ($o->refunds->isNotEmpty())
                    <div>
                        <div class="mb-1 font-semibold">Erstattungen</div>
                        @foreach ($o->refunds as $r)
                            <div class="flex gap-3 text-xs">
                                <span class="whitespace-nowrap tabular-nums">{{ $r->created_at->format('d.m. H:i') }}</span>
                                <span class="flex-1">
                                    {{ ['refunded' => 'erstattet', 'pending' => 'läuft', 'failed' => 'gescheitert', 'charged_back' => 'Rückbuchung'][$r->status] ?? $r->status }}
                                    @if ($r->source === 'external') · von außen @endif
                                    @if ($r->error)<span class="text-[color:var(--nx-danger)]"> · {{ $r->error }}</span>@endif
                                </span>
                                <span class="whitespace-nowrap tabular-nums {{ $r->status === 'failed' ? 'line-through' : '' }}">{{ $eur($r->amount_cents) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($showCancel)
                    <div class="space-y-3 rounded-[8px] border border-[color:var(--nx-danger)] p-3">
                        <x-nx-input-textarea name="cancelReason" label="Grund (steht in der Mail an den Kunden, optional)" rows="2" wire:model="cancelReason" />
                        @if ($o->status === \Platform\Webshop\Enums\OrderStatus::Confirmed)
                            <x-nx-input-checkbox name="cancelRefund" wire:model="cancelRefund" :label="'Über Mollie erstatten (' . $eur(max(0, $o->total_cents - (int) $o->payment?->refunded_cents)) . ')'" />
                        @endif
                        @error('cancel')<p class="m-0 text-xs text-[color:var(--nx-danger)]">{{ $message }}</p>@enderror
                    </div>
                @endif
            </div>

            <x-slot name="footer">
                <div class="flex w-full flex-wrap items-center justify-end gap-2">
                    @if ($o->status === \Platform\Webshop\Enums\OrderStatus::Confirmed)
                        <x-nx-button href="{{ \Platform\Webshop\Services\OrderMailer::belegLink($o) }}" target="_blank">
                            @svg('heroicon-o-document-text', 'w-4 h-4')<span>Beleg</span>
                        </x-nx-button>
                    @endif
                    @if ($o->status === \Platform\Webshop\Enums\OrderStatus::Cancelled
                        && $o->payment?->status === 'paid' && $o->payment->refunded_cents < $o->payment->amount_cents)
                        <x-nx-button wire:click="retryRefund" wire:loading.attr="disabled">
                            @svg('heroicon-o-arrow-path', 'w-4 h-4')<span>Rest erstatten ({{ $eur($o->payment->amount_cents - $o->payment->refunded_cents) }})</span>
                        </x-nx-button>
                    @endif
                    @if ($o->status !== \Platform\Webshop\Enums\OrderStatus::Cancelled)
                        @if ($showCancel)
                            <x-nx-button variant="ghost" wire:click="$set('showCancel', false)">Abbrechen</x-nx-button>
                            <x-nx-button variant="danger" wire:click="cancel" wire:loading.attr="disabled">Jetzt stornieren</x-nx-button>
                        @else
                            <x-nx-button variant="danger" wire:click="askCancel">Stornieren …</x-nx-button>
                        @endif
                    @endif
                </div>
            </x-slot>
        @endif
    </x-nx-modal>
</x-ui-page>
