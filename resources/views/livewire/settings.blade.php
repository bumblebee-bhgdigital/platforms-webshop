@php
    $st      = $this->status;
    $fehlt   = $st['missing'];
    $namen   = ['mollie' => 'Mollie (eingeschaltet und Schlüssel)', 'frontend_url' => 'Adresse des Shops', 'mail_channel_id' => 'E-Mail-Absender'];
    $felder  = [
        'name' => 'Firmenname', 'street' => 'Straße und Hausnummer', 'zip' => 'PLZ', 'city' => 'Ort',
        'email' => 'E-Mail', 'phone' => 'Telefon', 'tax_number' => 'Steuernummer', 'vat_id' => 'USt-IdNr.',
    ];
@endphp

<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Einstellungen" icon="heroicon-o-cog-6-tooth" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Webshop', 'href' => route('webshop.dashboard'), 'icon' => 'shopping-bag'],
            ['label' => 'Einstellungen'],
        ]" />
    </x-slot>

    <x-ui-page-container width="contained">
    <form wire:submit="save" class="space-y-5">
        @if (session('webshop.flash'))
            <x-nx-callout variant="success">{{ session('webshop.flash') }}</x-nx-callout>
        @endif

        @if ($fehlt)
            <x-nx-callout variant="warning" title="Noch nicht bereit für Bestellungen">
                Es fehlt: {{ collect($fehlt)->map(fn ($m) => $namen[$m] ?? ('Beleg: ' . ($felder[str_replace('issuer.', '', $m)] ?? $m)))->join(', ') }}.
            </x-nx-callout>
        @else
            <x-nx-callout variant="success">Alles da, was für Bestellungen gebraucht wird.</x-nx-callout>
        @endif

        <x-nx-card>
            <h2 class="m-0 mb-3 text-sm font-semibold text-[color:var(--nx-text)]">Bezahlung (Mollie)</h2>
            <div class="space-y-3">
                <div class="flex flex-wrap items-center gap-4">
                    <x-nx-input-checkbox name="form.mollie_enabled" label="Mollie eingeschaltet" wire:model="form.mollie_enabled" />
                    <div class="w-56">
                        <x-nx-input-select name="form.mollie_mode" size="sm" wire:model="form.mollie_mode"
                            :options="[['value' => 'test', 'label' => 'Testbetrieb (kein echtes Geld)'], ['value' => 'live', 'label' => 'Echtbetrieb']]" />
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-nx-input-text type="password" name="testKey" label="Test-Schlüssel" wire:model="testKey" autocomplete="off"
                        :placeholder="$st['mollie_test_key_set'] ? 'gespeichert – leer lassen, um ihn zu behalten' : 'test_…'" />
                    <x-nx-input-text type="password" name="liveKey" label="Live-Schlüssel" wire:model="liveKey" autocomplete="off"
                        :placeholder="$st['mollie_live_key_set'] ? 'gespeichert – leer lassen, um ihn zu behalten' : 'live_…'" />
                </div>
            </div>
        </x-nx-card>

        <x-nx-card>
            <h2 class="m-0 mb-3 text-sm font-semibold text-[color:var(--nx-text)]">Shop und Mails</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-nx-input-text name="form.frontend_url" label="Adresse des Shops" wire:model="form.frontend_url" placeholder="https://webshop.culinaria-wuppertal.de" hint="dorthin kommen Kunden nach dem Bezahlen zurück" />
                @if (count($this->channels))
                    <x-nx-input-select name="form.mail_channel_id" label="E-Mail-Absender (CRM-Kanal)" wire:model="form.mail_channel_id" :nullable="true" nullLabel="– keiner –" :options="$this->channels" />
                @else
                    <x-nx-input-text type="number" name="form.mail_channel_id" label="E-Mail-Absender (CRM-Kanal-ID)" wire:model="form.mail_channel_id" hint="kein Postmark-Kanal im CRM gefunden" />
                @endif
            </div>
        </x-nx-card>

        <x-nx-card>
            <h2 class="m-0 mb-1 text-sm font-semibold text-[color:var(--nx-text)]">Angaben auf dem Kaufbeleg</h2>
            <p class="m-0 mb-3 text-xs text-[color:var(--nx-muted)]">Name und Anschrift sind Pflicht, sonst gilt der Beleg nicht als Kleinbetragsrechnung.</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($felder as $k => $label)
                    <x-nx-input-text name="issuer.{{ $k }}" :label="$label" wire:model="issuer.{{ $k }}" :required="in_array($k, ['name', 'street', 'zip', 'city'], true)" />
                @endforeach
            </div>
            <div class="mt-3">
                <x-nx-input-textarea name="form.receipt_footer" label="Fußzeile auf dem Beleg (optional)" rows="2" wire:model="form.receipt_footer" />
            </div>
        </x-nx-card>

        <x-nx-card>
            <h2 class="m-0 mb-3 text-sm font-semibold text-[color:var(--nx-text)]">Bestellnummern und Rechnungen</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-nx-input-text name="form.order_number_prefix" label="Kürzel der Bestellnummer" wire:model="form.order_number_prefix" hint="z. B. WS → WS-2027-00001" />
                <x-nx-input-text name="form.invoice_threshold" label="Rechnungsgrenze in €" wire:model="form.invoice_threshold" hint="bis hier gilt der Kaufbeleg als Rechnung" />
            </div>
        </x-nx-card>

        @error('settings')<x-nx-callout variant="danger">{{ $message }}</x-nx-callout>@enderror

        <div class="flex justify-end">
            <x-nx-button variant="primary" type="submit" wire:loading.attr="disabled">Speichern</x-nx-button>
        </div>
    </form>
    </x-ui-page-container>
</x-ui-page>
