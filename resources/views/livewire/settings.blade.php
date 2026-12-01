@php
    $st        = $this->status;
    $kat       = \Platform\Webshop\Livewire\Settings::KATEGORIEN;
    $payReady  = $st['mollie_enabled'] && ($st['mollie_mode'] === 'live' ? $st['mollie_live_key_set'] : $st['mollie_test_key_set']);
    $namen     = ['mollie' => 'Zahlung', 'frontend_url' => 'Shop', 'guest_api' => 'Shop', 'mail_channel_id' => 'Benachrichtigungen'];
    $fehltKat  = collect($st['missing'])->map(fn ($m) => $namen[$m] ?? 'Belege & Nummern')->unique()->values();

    $klassen = fn (bool $ist) => 'flex w-full items-center gap-3 rounded-md p-2 text-left text-sm font-medium transition-colors '
        . ($ist
            ? 'bg-[color:var(--nx-active)] font-semibold text-[color:var(--nx-text)]'
            : 'text-[color:var(--nx-text)] hover:bg-[color:var(--nx-hover)]');
@endphp

<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Einstellungen" icon="heroicon-o-cog-6-tooth" />
    </x-slot>

    {{-- Kategorien in der zweiten Leiste, wie bei PausePlus. Eigenes Markup
         statt x-ui-sidebar-item: das hängt an der Alpine-Variable „collapsed“
         der Hauptleiste, die es hier nicht gibt. Ein Punkt zeigt, wo für
         Bestellungen noch etwas fehlt. --}}
    <x-slot name="sidebar">
        <x-ui-page-sidebar title="Einstellungen" width="w-64" :defaultOpen="true" side="left">
            <div class="flex flex-col gap-4 p-3">
                <div class="flex flex-col gap-1">
                    <span class="px-1 pb-1 text-xs font-medium tracking-wide text-[color:var(--nx-faint)]">Einstellungen</span>
                    @foreach ($kat as $key => $k)
                        <button type="button" wire:click="$set('tab', '{{ $key }}')" class="{{ $klassen($tab === $key) }}">
                            @svg($k['icon'], 'w-4 h-4 shrink-0 text-[color:var(--nx-muted)]')
                            <span>{{ $k['label'] }}</span>
                            @if ($this->fehltIn($key))
                                <span class="ml-auto rounded-full" style="width: 8px; height: 8px; background: var(--nx-danger);" title="Hier fehlt noch etwas"></span>
                            @endif
                        </button>
                    @endforeach
                </div>
            </div>
        </x-ui-page-sidebar>
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Einstellungen', 'href' => route('webshop.settings')],
            ['label' => $kat[$tab]['label'] ?? 'Einstellungen'],
        ]">
            {{-- Rückmeldung in der Leiste: liegt außerhalb des scrollenden
                 Bereichs und ist damit immer zu sehen. Farbe per style. --}}
            <span
                x-data="{ show: false, timer: null }"
                x-on:webshop-saved.window="
                    show = true;
                    clearTimeout(timer);
                    timer = setTimeout(() => show = false, 2500);
                "
                x-show="show"
                x-transition.opacity.duration.200ms
                role="status"
                aria-live="polite"
                class="flex items-center gap-1 text-xs"
                style="display: none; color: var(--nx-success);"
            >
                @svg('heroicon-o-check-circle', 'w-4 h-4')
                <span>Gespeichert</span>
            </span>
            <x-nx-button variant="primary" wire:click="save" wire:loading.attr="disabled">Speichern</x-nx-button>
        </x-ui-page-actionbar>
    </x-slot>

    <x-ui-page-container width="contained">
    <div class="max-w-2xl space-y-5">

    @error('settings')<x-nx-callout variant="danger">{{ $message }}</x-nx-callout>@enderror

    @if ($fehltKat->isNotEmpty())
        <x-nx-callout variant="warning" title="Noch nicht vollständig eingerichtet">
            Es fehlt noch etwas unter: {{ $fehltKat->join(', ') }}.
        </x-nx-callout>
    @endif

    @switch($tab)
        @case('zahlung')
            <x-nx-card flush>
                <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                    @svg('heroicon-o-credit-card', 'w-4 h-4 text-[color:var(--nx-muted)]')
                    <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Zahlung (Mollie)</h2>
                    @if ($payReady)
                        <span class="ml-auto inline-flex items-center gap-1 rounded-full bg-[rgba(47,158,68,.12)] px-2 py-0.5 text-[11px] font-medium text-[color:var(--nx-success)]">
                            @svg('heroicon-o-check', 'w-3.5 h-3.5') aktiv ({{ $st['mollie_mode'] === 'live' ? 'Live' : 'Test' }})
                        </span>
                    @elseif ($st['without_payment_active'])
                        <span class="ml-auto text-[11px] font-medium" style="color: var(--nx-warning, #b45309);">Testbetrieb ohne Bezahlung</span>
                    @else
                        <span class="ml-auto text-[11px] text-[color:var(--nx-muted)]">nicht aktiv – es kann nicht bestellt werden</span>
                    @endif
                </div>
                <div class="p-5 space-y-4">
                    <label class="flex items-center gap-2 text-sm text-[color:var(--nx-text)] cursor-pointer">
                        <input wire:model="form.mollie_enabled" type="checkbox" class="rounded-[4px] accent-[var(--nx-accent)]" />
                        Mollie-Zahlungen aktivieren
                    </label>

                    <x-nx-input-select
                        name="form.mollie_mode"
                        label="Modus"
                        :options="[
                            ['value' => 'test', 'label' => 'Test (Sandbox)'],
                            ['value' => 'live', 'label' => 'Live (echte Zahlungen)'],
                        ]"
                        wire:model="form.mollie_mode"
                    />

                    <x-nx-callout variant="info" title="Woher kommen die Schlüssel?">
                        Im Mollie-Dashboard unter <strong>Entwickler → API-Keys</strong>. Dort stehen zwei:
                        der <code>test_…</code> für Probebestellungen ohne echtes Geld und der
                        <code>live_…</code> für den Betrieb. Der Live-Schlüssel funktioniert erst, wenn
                        Mollie das Konto geprüft und freigegeben hat.
                        <a href="https://my.mollie.com/dashboard/developers/api-keys" target="_blank" rel="noopener noreferrer"
                            class="mt-1 inline-flex items-center gap-1 font-medium text-[color:var(--nx-accent)] hover:underline">
                            <span>Zum Mollie-Dashboard</span>
                            @svg('heroicon-o-arrow-top-right-on-square', 'w-3.5 h-3.5')
                        </a>
                    </x-nx-callout>

                    <x-nx-input-text
                        type="password"
                        name="testKey"
                        label="Test-API-Key"
                        wire:model="testKey"
                        :placeholder="$st['mollie_test_key_set'] ? '•••••••• (gespeichert – zum Ändern neuen Key eingeben)' : 'test_...'"
                        autocomplete="off"
                    />
                    <x-nx-input-text
                        type="password"
                        name="liveKey"
                        label="Live-API-Key"
                        wire:model="liveKey"
                        :placeholder="$st['mollie_live_key_set'] ? '•••••••• (gespeichert – zum Ändern neuen Key eingeben)' : 'live_...'"
                        autocomplete="off"
                    />

                    {{-- Die Adresse geht bei jeder Zahlung im Aufruf mit
                         (MollieGateway, webhookUrl). Zu sehen ist sie trotzdem
                         wert, für Rückfragen beim Mollie-Support. --}}
                    <div x-data="{
                        kopiert: false,
                        kopieren() {
                            const text = this.$refs.url.textContent.trim();
                            const fertig = () => { this.kopiert = true; setTimeout(() => this.kopiert = false, 2000); };
                            if (navigator.clipboard && navigator.clipboard.writeText) {
                                navigator.clipboard.writeText(text).then(fertig).catch(() => this.ersatzweg(text, fertig));
                            } else {
                                this.ersatzweg(text, fertig);
                            }
                        },
                        ersatzweg(text, fertig) {
                            const feld = document.createElement('textarea');
                            feld.value = text;
                            feld.setAttribute('readonly', '');
                            feld.style.position = 'fixed';
                            feld.style.opacity = '0';
                            document.body.appendChild(feld);
                            feld.select();
                            try { document.execCommand('copy'); fertig(); } finally { feld.remove(); }
                        },
                    }">
                        <p class="m-0 text-[12px] font-medium text-[color:var(--nx-muted)]">Webhook-URL (Rückmeldung von Mollie)</p>
                        <div class="mt-1 flex items-start gap-2">
                            <code x-ref="url" class="min-w-0 flex-1 break-all rounded-[8px] bg-[color:var(--nx-bg)] px-3 py-2 text-xs text-[color:var(--nx-text)]">{{ route('webshop.api.payment.webhook') }}</code>
                            <x-nx-button icon variant="ghost" type="button" @click="kopieren()"
                                ::title="kopiert ? 'Kopiert' : 'In die Zwischenablage kopieren'">
                                <span x-show="! kopiert">@svg('heroicon-o-clipboard-document', 'w-4 h-4')</span>
                                <span x-show="kopiert" x-cloak style="color: var(--nx-success);">@svg('heroicon-o-check', 'w-4 h-4')</span>
                            </x-nx-button>
                        </div>
                        <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">
                            Wird bei jeder Zahlung automatisch mitgeschickt – im Mollie-Dashboard ist
                            dafür nichts einzutragen. Sie muss aber öffentlich erreichbar sein; auf
                            localhost erhält Mollie keinen Callback.
                        </p>
                    </div>
                </div>
            </x-nx-card>

            {{-- Zum Ausprobieren ohne Mollie-Konto. Laut, weil es im Betrieb
                 kostenlose Bestellungen hieße – greift aber nur, solange kein
                 gültiger Mollie-Schlüssel eingeschaltet ist. --}}
            <x-nx-card flush>
                <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                    @svg('heroicon-o-beaker', 'w-4 h-4 text-[color:var(--nx-muted)]')
                    <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Testbetrieb</h2>
                </div>
                <div class="p-5 space-y-3">
                    <label class="flex items-start gap-2 text-sm text-[color:var(--nx-text)] cursor-pointer">
                        <input wire:model="form.without_payment" type="checkbox" class="mt-0.5 rounded-[4px] accent-[var(--nx-accent)]" />
                        <span>
                            Ohne Bezahlung testen
                            <span class="block text-[11px] text-[color:var(--nx-muted)]">Bestellungen gelten sofort als bezahlt, Mollie wird nicht gefragt. Sobald Mollie eingeschaltet ist und ein Schlüssel passt, wird wieder normal bezahlt.</span>
                        </span>
                    </label>
                    @if ($st['without_payment_active'])
                        <x-nx-callout variant="warning">Gerade ist jede Bestellung kostenlos. Vor dem Start ausschalten.</x-nx-callout>
                    @endif
                </div>
            </x-nx-card>
            @break

        @case('belege')
            <x-nx-card flush>
                <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                    @svg('heroicon-o-building-office-2', 'w-4 h-4 text-[color:var(--nx-muted)]')
                    <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Rechnungsangaben (Aussteller)</h2>
                </div>
                <div class="p-5 space-y-3">
                    <p class="text-[11px] text-[color:var(--nx-muted)] m-0">Diese Firmendaten erscheinen auf dem Kaufbeleg. Name und Anschrift sind Pflicht, sonst gilt der Beleg nicht als Kleinbetragsrechnung.</p>
                    <x-nx-input-text name="issuer.name" label="Firmenname" size="sm" wire:model="issuer.name" placeholder="Musterkatering GmbH" />
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2"><x-nx-input-text name="issuer.street" label="Straße & Nr." size="sm" wire:model="issuer.street" /></div>
                        <x-nx-input-text name="issuer.zip" label="PLZ" size="sm" wire:model="issuer.zip" />
                    </div>
                    <x-nx-input-text name="issuer.city" label="Ort" size="sm" wire:model="issuer.city" />
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <x-nx-input-text name="issuer.vat_id" label="USt-IdNr" size="sm" wire:model="issuer.vat_id" placeholder="DE123456789" />
                        <x-nx-input-text name="issuer.tax_number" label="Steuernummer" size="sm" wire:model="issuer.tax_number" />
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <x-nx-input-text name="issuer.email" label="E-Mail" size="sm" wire:model="issuer.email" />
                        <x-nx-input-text name="issuer.phone" label="Telefon" size="sm" wire:model="issuer.phone" />
                    </div>
                    <x-nx-input-textarea name="form.receipt_footer" label="Fußzeile auf dem Beleg (optional)" rows="2" wire:model="form.receipt_footer" />
                </div>
            </x-nx-card>

            <x-nx-card flush>
                <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                    @svg('heroicon-o-hashtag', 'w-4 h-4 text-[color:var(--nx-muted)]')
                    <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Bestellnummern und Rechnungen</h2>
                </div>
                <div class="p-5">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <x-nx-input-text name="form.order_number_prefix" label="Kürzel der Bestellnummer" size="sm" wire:model="form.order_number_prefix" />
                        <x-nx-input-text name="form.invoice_threshold" label="Rechnungsgrenze in €" size="sm" wire:model="form.invoice_threshold" />
                    </div>
                    <p class="mt-1 text-[11px] text-[color:var(--nx-muted)] m-0">Aus „WS“ wird z. B. WS-2027-00001. Bis zur Rechnungsgrenze gilt der Kaufbeleg als Rechnung.</p>
                </div>
            </x-nx-card>
            @break

        @case('benachrichtigungen')
            <x-nx-card flush>
                <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                    @svg('heroicon-o-envelope', 'w-4 h-4 text-[color:var(--nx-muted)]')
                    <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Bestellbestätigung (E-Mail)</h2>
                </div>
                <div class="p-5">
                    @if (count($this->channels))
                        <x-nx-input-select
                            name="form.mail_channel_id"
                            label="Absender für Bestätigung, Storno und Beleg"
                            :options="$this->channels"
                            :nullable="true"
                            nullLabel="— kein Versand —"
                            wire:model="form.mail_channel_id"
                        />
                        <p class="mt-1 text-[11px] text-[color:var(--nx-muted)]">Wähle den Postmark-Absender aus dem CRM. <strong>Ohne Auswahl gehen keine Mails raus</strong> – Kunden bekommen dann weder Bestätigung noch Beleg.</p>
                    @else
                        <p class="text-[11px] text-[color:var(--nx-muted)] m-0">Es sind keine aktiven Postmark-E-Mail-Absender im CRM vorhanden. Lege zuerst im CRM einen E-Mail-Channel (Provider Postmark) an – dann kannst du ihn hier auswählen.</p>
                    @endif
                </div>
            </x-nx-card>
            @break

        @default
            <x-nx-card flush>
                <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                    @svg('heroicon-o-globe-alt', 'w-4 h-4 text-[color:var(--nx-muted)]')
                    <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Bestellseite</h2>
                </div>
                <div class="p-5">
                    <x-nx-input-text name="form.frontend_url" label="Adresse des Shops" size="sm" wire:model="form.frontend_url" placeholder="https://webshop.culinaria-wuppertal.de" />
                    <p class="mt-1 text-[11px] text-[color:var(--nx-muted)] m-0">Die Seite, auf der Kunden bestellen. Dorthin schickt Mollie sie nach dem Bezahlen zurück.</p>
                </div>
            </x-nx-card>

            <x-nx-card flush>
                <div class="flex items-center gap-2 border-b border-[color:var(--nx-line)] px-4 py-3">
                    @svg('heroicon-o-link', 'w-4 h-4 text-[color:var(--nx-muted)]')
                    <h2 class="m-0 text-xs font-semibold text-[color:var(--nx-text)]">Verbindung zur Bestellseite</h2>
                    @if ($st['guest_api_active'])
                        <span class="ml-auto inline-flex items-center gap-1 rounded-full bg-[rgba(47,158,68,.12)] px-2 py-0.5 text-[11px] font-medium text-[color:var(--nx-success)]">
                            @svg('heroicon-o-check', 'w-3.5 h-3.5') verbunden
                        </span>
                    @else
                        <span class="ml-auto text-[11px] text-[color:var(--nx-muted)]">nicht verbunden</span>
                    @endif
                </div>
                <div class="p-5 space-y-3">
                    @if ($st['guest_api_from_env'])
                        <p class="m-0 text-[11px] text-[color:var(--nx-muted)]">Auf diesem Server ist das Team der Bestellseite fest eingestellt (WEBSHOP_GUEST_TEAM_ID){{ $st['guest_api_active'] ? ' – es ist dieses.' : ' – es ist ein anderes.' }} Der Schalter hier wirkt dann nicht.</p>
                    @else
                        <label class="flex items-start gap-2 text-sm text-[color:var(--nx-text)] cursor-pointer">
                            <input wire:model="form.guest_api_enabled" type="checkbox" class="mt-0.5 rounded-[4px] accent-[var(--nx-accent)]" />
                            <span>
                                Bestellseite mit diesem Team verbinden
                                <span class="block text-[11px] text-[color:var(--nx-muted)]">Die Bestellseite zeigt dann die Aktionen dieses Teams. Es kann immer nur ein Team verbunden sein.</span>
                            </span>
                        </label>
                    @endif
                </div>
            </x-nx-card>
    @endswitch

    </div>
    </x-ui-page-container>
</x-ui-page>
