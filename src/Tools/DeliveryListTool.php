<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Services\Betrieb\Auswertung;

class DeliveryListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.deliveries.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/deliveries - Lieferliste: je Lieferzeit die Stände (natürlich sortiert) mit Firma, Kontakt, '
            . 'Telefon, Anmerkung und Positionen; nur bezahlte Bestellungen. Pflicht: shop. Optional: slot (key aus '
            . 'webshop.production.GET, z. B. "2027-01-31|12:00|12:00 Uhr").';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop' => self::SHOP_PARAM,
            'slot' => ['type' => 'string'],
        ], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);

        return ToolResult::success(['deliveries' => Auswertung::lieferliste($shop, $args['slot'] ?? null)]);
    }
}
