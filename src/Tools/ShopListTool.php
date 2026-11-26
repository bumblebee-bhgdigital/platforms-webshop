<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Support\Darstellung;

class ShopListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.shops.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/shops - Listet die Aktionen (Shops) des Teams. Mit "shop" (uuid, id oder slug) kommt EINE Aktion '
            . 'mit Lieferzeiten, Sortiment und Zählern. order_deadline ist der tatsächlich geltende Bestellschluss, '
            . 'orderable_now/order_blocker sagen, ob gerade bestellt werden kann und warum nicht. Optional: status.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop'   => self::SHOP_PARAM,
            'status' => ['type' => 'string', 'enum' => ShopStatus::values()],
        ]];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        if (! empty($args['shop'])) {
            $shop = $this->shop($teamId, $args['shop'])->load(['slots', 'products']);

            return ToolResult::success(Darstellung::shop($shop, true));
        }

        $shops = Shop::withoutGlobalScope('team')->where('team_id', $teamId)
            ->when($args['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('first_day')->get();

        return ToolResult::success([
            'count' => $shops->count(),
            'shops' => $shops->map(fn (Shop $s) => Darstellung::shop($s))->all(),
        ]);
    }
}
