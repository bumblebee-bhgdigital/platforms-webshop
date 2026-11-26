<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Setting;
use Platform\Webshop\Support\Darstellung;

class SettingsGetTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.settings.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/settings - Einstellungen des Webshops: Mollie (ob Schlüssel hinterlegt sind, nicht die Schlüssel), '
            . 'Mail-Absender (CRM-Kanal), Belegangaben (Aussteller), Frontend-Adresse, Bestellnummer-Präfix, Rechnungsgrenze. '
            . 'ready_for_orders sagt, ob bestellt und bezahlt werden kann; missing nennt, was fehlt.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass()];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        return ToolResult::success(Darstellung::settings(Setting::forTeam($teamId)));
    }
}
