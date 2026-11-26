<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Enums\ShopStatus;

class ShopDeleteTool extends WebshopTool
{
    protected array $sideEffects = ['deletes'];

    public function getName(): string { return 'webshop.shops.DELETE'; }

    public function getDescription(): string
    {
        return 'DELETE /webshop/shops - Löscht eine Aktion samt Lieferzeiten, Sortiment-Zuordnung, Ständen und Codes. '
            . 'Nur im Status draft – alles andere war schon für Kunden sichtbar und wird archiviert (webshop.shops.PUT status=archived).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['shop' => self::SHOP_PARAM], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);

        if ($shop->status !== ShopStatus::Draft) {
            return ToolResult::error('Nur Entwürfe lassen sich löschen. Diese Aktion stattdessen archivieren.', 'NOT_DRAFT');
        }

        $shop->delete();

        return ToolResult::success(['deleted' => true, 'uuid' => $shop->uuid]);
    }
}
