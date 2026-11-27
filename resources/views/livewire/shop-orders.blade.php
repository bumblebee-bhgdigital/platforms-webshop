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
            ['label' => $shop->name],
        ]">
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

        <div class="ws-no-print">
            <x-nx-stat-grid :cols="4">
                <x-nx-stat label="Bezahlt" :value="$stats['confirmed']" :hint="$eur($stats['revenue_cents'])" />
                <x-nx-stat label="Offen" :value="$stats['pending']" hint="Zahlung läuft" />
                <x-nx-stat label="Storniert" :value="$stats['cancelled']" />
                <x-nx-stat label="Rechnung nötig" :value="$stats['needs_invoice']" :hint="'über ' . $eur(\Platform\Webshop\Models\Setting::forTeam($shop->team_id)->invoice_threshold_cents)" />
            </x-nx-stat-grid>
        </div>

        <x-nx-tabs class="ws-no-print mb-0">
            @foreach ($tabs as $key => [$label, $icon])
                <button type="button" wire:click="$set('ansicht', '{{ $key }}')"
                    class="flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium transition-colors
                        {{ $ansicht === $key ? 'border-[color:var(--nx-accent)] text-[color:var(--nx-text)]' : 'border-transparent text-[color:var(--nx-muted)] hover:text-[color:var(--nx-text)]' }}">
                    @svg($icon, 'w-4 h-4')
                    <span>{{ $label }}</span>
                </button>
            @endforeach
        </x-nx-tabs>

        {{-- Filter --}}
        <div class="ws-no-print flex flex-wrap items-end gap-3">
            @if ($ansicht === 'bestellungen')
                <div class="w-40">
                    <x-nx-input-select name="status" label="Status" size="sm" wire:model.live="status" :nullable="true" nullLabel="Alle"
                        :options="[['value' => 'confirmed', 'label' => 'Bezahlt'], ['value' => 'pending', 'label' => 'Offen'], ['value' => 'cancelled', 'label' => 'Storniert']]" />
                </div>
            @endif
            @if ($ansicht !== 'produktion')
                <div class="w-56">
                    <x-nx-input-select name="lieferzeit" label="Lieferzeit" size="sm" wire:model.live="lieferzeit" :nullable="true" nullLabel="Alle" :options="$slotOptions" />
                </div>
            @endif
            @if ($ansicht === 'bestellungen')
                <div class="min-w-[200px] flex-1">
                    <x-nx-input-text name="search" label="Suche" size="sm" wire:model.live.debounce.300ms="search" placeholder="Nummer, Firma, Name, E-Mail, Stand" />
                </div>
                <div class="pb-1.5">
                    <x-nx-input-checkbox name="onlyInvoice" label="nur Rechnung nötig" wire:model.live="onlyInvoice" />
                </div>
            @endif
        </div>

        {{-- ============ Bestellungen ============ --}}
        @if ($ansicht === 'bestellungen')
            <x-nx-card flush>
                <x-nx-table>
                    <x-nx-table-header>
                        <x-nx-table-header-cell>Nummer</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Stand</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Firma / Kontakt</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Lieferzeiten</x-nx-table-header-cell>
                        <x-nx-table-header-cell align="right">Summe</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Status</x-nx-table-header-cell>
                        <x-nx-table-header-cell>Bestellt</x-nx-table-header-cell>
                    </x-nx-table-header>
                    <x-nx-table-body>
                        @forelse ($this->orders as $o)
                            <x-nx-table-row wire:key="o-{{ $o->id }}" wire:click="openDetail({{ $o->id }})" class="cursor-pointer">
                                <x-nx-table-cell class="whitespace-nowrap font-medium tabular-nums">{{ $o->number }}</x-nx-table-cell>
                                <x-nx-table-cell class="whitespace-nowrap">{{ $o->stand_number ?? '–' }}</x-nx-table-cell>
                                <x-nx-table-cell>
                                    <span class="font-medium text-[color:var(--nx-text)]">{{ $o->company ?: $o->contact_name }}</span>
                                    @if ($o->company)<span class="block text-xs text-[color:var(--nx-faint)]">{{ $o->contact_name }}</span>@endif
                                </x-nx-table-cell>
                                <x-nx-table-cell class="text-xs text-[color:var(--nx-muted)]">
                                    {{ $o->deliveries->map(fn ($d) => ($shop->isMultiDay() ? $d->date->format('d.m. ') : '') . $d->label)->join(', ') }}
                                </x-nx-table-cell>
                                <x-nx-table-cell align="right" class="whitespace-nowrap tabular-nums">
                                    {{ $eur($o->total_cents) }}
                                    @if ($o->payment?->refunded_cents)
                                        <span class="block text-xs text-[color:var(--nx-danger)]">− {{ $eur($o->payment->refunded_cents) }}</span>
                                    @endif
                                </x-nx-table-cell>
                                <x-nx-table-cell class="whitespace-nowrap">
                                    <x-nx-badge :variant="$badge($o->status)">{{ $o->status->label() }}</x-nx-badge>
                                    @if ($o->needs_invoice)<x-nx-badge variant="info">Rechnung</x-nx-badge>@endif
                                </x-nx-table-cell>
                                <x-nx-table-cell class="whitespace-nowrap text-xs tabular-nums text-[color:var(--nx-muted)]">{{ $o->created_at->format('d.m. H:i') }}</x-nx-table-cell>
                            </x-nx-table-row>
                        @empty
                            <tr><td colspan="7"><x-nx-empty icon="heroicon-o-inbox">Keine Bestellungen für diese Auswahl.</x-nx-empty></td></tr>
                        @endforelse
                    </x-nx-table-body>
                </x-nx-table>
            </x-nx-card>
            <div class="ws-no-print">{{ $this->orders->links() }}</div>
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
