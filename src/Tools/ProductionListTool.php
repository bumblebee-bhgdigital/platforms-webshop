<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Services\Betrieb\Auswertung;

class ProductionListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.production.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/production - Produktionsliste einer Aktion: je Artikel (und Sorte) die Menge je Lieferzeit, '
            . 'nur bezahlte Bestellungen. Pflicht: shop.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['shop' => self::SHOP_PARAM], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $p = Auswertung::produktion($this->shop($teamId, $args['shop'] ?? null));

        return ToolResult::success([
            'slots' => array_map(fn ($s) => ['key' => $s['key'], 'title' => $s['title'], 'orders' => $s['orders']], $p['slots']),
            'rows'  => $p['rows'],
        ]);
    }
}
