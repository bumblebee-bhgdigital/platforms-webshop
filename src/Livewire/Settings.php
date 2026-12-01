<?php

namespace Platform\Webshop\Livewire;

use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Platform\Webshop\Livewire\Concerns\NutztWerkzeuge;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Support\Money;

/**
 * Einstellungen des Webshops im Team: Mollie, Absender der Mails, Angaben
 * für den Kaufbeleg, Frontend-Adresse, Nummernkreis, Rechnungsgrenze.
 *
 * Mollie-Schlüssel werden nie angezeigt. Ein leeres Feld lässt den
 * gespeicherten Schlüssel, wie er ist.
 *
 * Aufbau wie die PausePlus-Einstellungen: Kategorien in der zweiten Leiste,
 * aber EINE Komponente mit EINEM Speichern. Ein Wechsel der Kategorie ist
 * ein $set, keine Navigation - Livewire hält auch die gerade nicht
 * gezeichneten Felder, es geht also keine Eingabe verloren.
 */
class Settings extends Component
{
    use NutztWerkzeuge;

    public const KATEGORIEN = [
        'shop'               => ['label' => 'Shop',               'icon' => 'heroicon-o-globe-alt',   'fehlt' => ['frontend_url', 'guest_api']],
        'zahlung'            => ['label' => 'Zahlung',            'icon' => 'heroicon-o-credit-card', 'fehlt' => ['mollie']],
        'belege'             => ['label' => 'Belege & Nummern',   'icon' => 'heroicon-o-printer',     'fehlt' => ['issuer.']],
        'benachrichtigungen' => ['label' => 'Benachrichtigungen', 'icon' => 'heroicon-o-envelope',    'fehlt' => ['mail_channel_id']],
    ];

    #[Url]
    public string $tab = 'shop';

    public array $form = [];

    public array $issuer = [];

    public string $testKey = '';

    public string $liveKey = '';

    /**
     * Stand beim Laden. Gespeichert wird nur, was davon abweicht – sonst
     * überschreibt eine länger offene Seite, was inzwischen jemand anders
     * (oder ein Werkzeug über MCP) geändert hat.
     */
    #[Locked]
    public array $geladen = [];

    public function mount(): void
    {
        if (! isset(self::KATEGORIEN[$this->tab])) {
            $this->tab = 'shop';
        }
        $this->laden();
    }

    protected function laden(): void
    {
        $s = $this->setting;

        $this->form = [
            'mollie_enabled'      => (bool) $s->mollie_enabled,
            'mollie_mode'         => $s->mollie_mode ?: 'test',
            'without_payment'     => (bool) $s->without_payment,
            'guest_api_enabled'   => (bool) $s->guest_api_enabled,
            'mail_channel_id'     => $s->mail_channel_id ? (string) $s->mail_channel_id : '',
            'frontend_url'        => (string) $s->frontend_url,
            'order_number_prefix' => (string) $s->order_number_prefix,
            'invoice_threshold'   => Money::input($s->invoice_threshold_cents),
            'receipt_footer'      => (string) $s->receipt_footer,
        ];
        $this->issuer  = array_map(fn ($v) => (string) $v, $s->issuer());
        $this->testKey = $this->liveKey = '';
        $this->geladen = $this->werte();
    }

    /** Formular in der Form, die das Werkzeug erwartet. */
    protected function werte(): array
    {
        $f = $this->form;

        return [
            'mollie_enabled'      => (bool) $f['mollie_enabled'],
            'mollie_mode'         => (string) $f['mollie_mode'],
            'without_payment'     => (bool) $f['without_payment'],
            'guest_api_enabled'   => (bool) $f['guest_api_enabled'],
            'mail_channel_id'     => (string) $f['mail_channel_id'] !== '' ? (int) $f['mail_channel_id'] : null,
            'frontend_url'        => trim((string) $f['frontend_url']) ?: null,
            'order_number_prefix' => strtoupper(trim((string) $f['order_number_prefix'])) ?: 'WS',
            'invoice_threshold'   => trim((string) $f['invoice_threshold']) ?: '250',
            'receipt_footer'      => trim((string) $f['receipt_footer']) ?: null,
            'issuer'              => array_map(fn ($v) => trim((string) $v) ?: null, $this->issuer),
        ];
    }

    #[Computed]
    public function setting(): Setting
    {
        return Setting::forTeam((int) auth()->user()->currentTeam->id);
    }

    #[Computed]
    public function status(): array
    {
        return Darstellung::settings($this->setting);
    }

    /**
     * Kategorien, in denen für Bestellungen noch etwas fehlt – für die Punkte
     * in der zweiten Leiste, auch auf der Seite Allergene & Zusatzstoffe.
     *
     * @return list<string>
     */
    public static function fehlendeKategorien(): array
    {
        $missing = Darstellung::settings(Setting::forTeam((int) auth()->user()->currentTeam->id))['missing'];

        return array_values(array_filter(array_keys(self::KATEGORIEN), function ($k) use ($missing) {
            foreach ($missing as $m) {
                foreach (self::KATEGORIEN[$k]['fehlt'] as $praefix) {
                    if (str_starts_with($m, $praefix)) {
                        return true;
                    }
                }
            }

            return false;
        }));
    }

    public function updatedTab(): void
    {
        if (! isset(self::KATEGORIEN[$this->tab])) {
            $this->tab = 'shop';
        }
    }

    /** E-Mail-Kanäle (Postmark) aus dem CRM, falls installiert. */
    #[Computed]
    public function channels(): array
    {
        if (! class_exists(\Platform\Crm\Models\CommsChannel::class)) {
            return [];
        }

        return \Platform\Crm\Models\CommsChannel::query()
            ->where('team_id', auth()->user()->currentTeam->id)
            ->where('type', 'email')
            ->where('provider', 'postmark')
            ->where('is_active', true)
            ->get()
            ->map(fn ($c) => ['value' => (string) $c->id, 'label' => trim(($c->name ?? 'Kanal ' . $c->id) . ($c->sender_identifier ? ' (' . $c->sender_identifier . ')' : ''))])
            ->all();
    }

    public function save(): void
    {
        $jetzt = $this->werte();
        $args  = [];

        foreach ($jetzt as $k => $v) {
            if ($k === 'issuer') {
                $geaendert = array_filter($v, fn ($x, $f) => ($this->geladen['issuer'][$f] ?? null) !== $x, ARRAY_FILTER_USE_BOTH);
                if ($geaendert) {
                    $args['issuer'] = $geaendert;
                }
            } elseif (($this->geladen[$k] ?? null) !== $v) {
                $args[$k] = $v;
            }
        }

        if (trim($this->testKey) !== '') {
            $args['mollie_test_key'] = trim($this->testKey);
        }
        if (trim($this->liveKey) !== '') {
            $args['mollie_live_key'] = trim($this->liveKey);
        }

        if ($args === []) {
            $this->dispatch('webshop-saved');

            return;
        }

        if ($this->werkzeug('webshop.settings.PUT', $args, 'settings') !== null) {
            unset($this->setting, $this->status);
            $this->laden();
            $this->dispatch('webshop-saved');
        }
    }

    public function render()
    {
        return view('webshop::livewire.settings')->layout('platform::layouts.app');
    }
}
