<?php

namespace Platform\Webshop\Livewire;

use Livewire\Attributes\Computed;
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
 */
class Settings extends Component
{
    use NutztWerkzeuge;

    public array $form = [];

    public array $issuer = [];

    public string $testKey = '';

    public string $liveKey = '';

    public function mount(): void
    {
        $this->laden();
    }

    protected function laden(): void
    {
        $s = $this->setting;

        $this->form = [
            'mollie_enabled'      => (bool) $s->mollie_enabled,
            'mollie_mode'         => $s->mollie_mode ?: 'test',
            'mail_channel_id'     => $s->mail_channel_id ? (string) $s->mail_channel_id : '',
            'frontend_url'        => (string) $s->frontend_url,
            'order_number_prefix' => (string) $s->order_number_prefix,
            'invoice_threshold'   => Money::input($s->invoice_threshold_cents),
            'receipt_footer'      => (string) $s->receipt_footer,
        ];
        $this->issuer  = array_map(fn ($v) => (string) $v, $s->issuer());
        $this->testKey = $this->liveKey = '';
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
        $f = $this->form;

        $args = [
            'mollie_enabled'      => (bool) $f['mollie_enabled'],
            'mollie_mode'         => $f['mollie_mode'],
            'mail_channel_id'     => $f['mail_channel_id'] !== '' ? (int) $f['mail_channel_id'] : null,
            'frontend_url'        => trim($f['frontend_url']) ?: null,
            'order_number_prefix' => strtoupper(trim($f['order_number_prefix'])) ?: 'WS',
            'invoice_threshold'   => trim($f['invoice_threshold']) ?: '250',
            'receipt_footer'      => trim($f['receipt_footer']) ?: null,
            'issuer'              => array_map(fn ($v) => trim((string) $v) ?: null, $this->issuer),
        ];

        if (trim($this->testKey) !== '') {
            $args['mollie_test_key'] = trim($this->testKey);
        }
        if (trim($this->liveKey) !== '') {
            $args['mollie_live_key'] = trim($this->liveKey);
        }

        if ($this->werkzeug('webshop.settings.PUT', $args, 'settings') !== null) {
            unset($this->setting, $this->status);
            $this->laden();
            $this->gemeldet('Einstellungen gespeichert.');
        }
    }

    public function render()
    {
        return view('webshop::livewire.settings')->layout('platform::layouts.app');
    }
}
