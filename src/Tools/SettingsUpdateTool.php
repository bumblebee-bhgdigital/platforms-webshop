<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Support\Money;

class SettingsUpdateTool extends WebshopTool
{
    protected array $sideEffects = ['updates'];

    public function getName(): string { return 'webshop.settings.PUT'; }

    public function getDescription(): string
    {
        return 'PUT /webshop/settings - Ändert die Webshop-Einstellungen; nur übergebene Felder. mollie_enabled, mollie_mode (test|live), '
            . 'mollie_test_key (test_…), mollie_live_key (live_…) – Schlüssel werden verschlüsselt gespeichert und nie zurückgegeben. '
            . 'mail_channel_id (CRM-Kanal, E-Mail/Postmark), issuer {name, street, zip, city, email, phone, tax_number, vat_id} '
            . '(Pflicht für den Kaufbeleg: name, street, zip, city), frontend_url (z. B. https://webshop.culinaria-wuppertal.de), '
            . 'order_number_prefix (Vorgabe WS), invoice_threshold (Euro, Vorgabe 250), receipt_footer.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'mollie_enabled'      => ['type' => 'boolean'],
            'mollie_mode'         => ['type' => 'string', 'enum' => ['test', 'live']],
            'mollie_test_key'     => ['type' => ['string', 'null']],
            'mollie_live_key'     => ['type' => ['string', 'null']],
            'mail_channel_id'     => ['type' => ['integer', 'null']],
            'issuer'              => ['type' => 'object'],
            'frontend_url'        => ['type' => ['string', 'null']],
            'order_number_prefix' => ['type' => 'string'],
            'invoice_threshold'   => ['type' => ['number', 'string']],
            'receipt_footer'      => ['type' => ['string', 'null']],
        ]];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $data = $this->validate($args, [
            'mollie_enabled'      => 'sometimes|boolean',
            'mollie_mode'         => 'sometimes|in:test,live',
            'mollie_test_key'     => ['sometimes', 'nullable', 'string', 'starts_with:test_'],
            'mollie_live_key'     => ['sometimes', 'nullable', 'string', 'starts_with:live_'],
            'mail_channel_id'     => 'sometimes|nullable|integer|min:1',
            'issuer'              => 'sometimes|array',
            'issuer.*'            => 'nullable|string|max:255',
            'frontend_url'        => 'sometimes|nullable|url|starts_with:https://,http://',
            'order_number_prefix' => ['sometimes', 'string', 'max:20', 'regex:/^[A-Z0-9]+$/'],
            'invoice_threshold'   => 'sometimes',
            'receipt_footer'      => 'sometimes|nullable|string|max:2000',
        ]);

        if (array_key_exists('invoice_threshold', $data)) {
            $data['invoice_threshold_cents'] = Money::toCents($data['invoice_threshold']);
            unset($data['invoice_threshold']);
        }

        if (isset($data['issuer'])) {
            $data['issuer'] = array_intersect_key($data['issuer'], array_flip(Setting::ISSUER_FIELDS));
        }

        if (array_key_exists('frontend_url', $data) && $data['frontend_url']) {
            $data['frontend_url'] = rtrim($data['frontend_url'], '/');
        }

        $settings = Setting::forTeam($teamId);
        $settings->fill($data);
        $settings->team_id = $teamId;
        $settings->save();

        return ToolResult::success(Darstellung::settings($settings->fresh()), ['updated' => true]);
    }
}
