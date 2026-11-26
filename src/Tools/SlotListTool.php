<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Support\Darstellung;

class SlotListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.slots.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/slots - Listet die Lieferzeiten einer Aktion, nach Tag und Uhrzeit. Pflicht: shop.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['shop' => self::SHOP_PARAM], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $slots = $this->shop($teamId, $args['shop'] ?? null)->slots()->get();

        return ToolResult::success(['count' => $slots->count(), 'slots' => $slots->map(fn ($s) => Darstellung::slot($s))->all()]);
    }
}
