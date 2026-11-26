<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Support\Darstellung;

class StandListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.stands.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/stands - Listet die Stände einer Aktion in natürlicher Reihenfolge (A2 vor A10). Pflicht: shop. '
            . 'Optional: active (bool), search (Nummer oder Firma).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop' => self::SHOP_PARAM, 'active' => ['type' => 'boolean'], 'search' => ['type' => 'string'],
        ], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $staende = $this->shop($teamId, $args['shop'] ?? null)->stands()
            ->when(isset($args['active']), fn ($q) => $q->where('is_active', (bool) $args['active']))
            ->when($args['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('number', 'like', "%{$s}%")->orWhere('company', 'like', "%{$s}%")))
            ->get();

        return ToolResult::success(['count' => $staende->count(), 'stands' => $staende->map(fn ($s) => Darstellung::stand($s))->all()]);
    }
}
