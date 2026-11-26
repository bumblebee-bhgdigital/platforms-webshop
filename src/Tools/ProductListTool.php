<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Support\Darstellung;

class ProductListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.products.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/products - Listet die Produkte des Teams mit Preis (Euro), Steuersatz, Sorten und Kennzeichnung. '
            . 'Optional: category_id, active (bool), search (Name).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'category_id' => ['type' => 'integer'], 'active' => ['type' => 'boolean'], 'search' => ['type' => 'string'],
        ]];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $produkte = Product::withoutGlobalScope('team')->where('team_id', $teamId)
            ->with(['category', 'variants', 'allergens', 'additives'])
            ->when($args['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when(isset($args['active']), fn ($q) => $q->where('is_active', (bool) $args['active']))
            ->when($args['search'] ?? null, fn ($q, $s) => $q->where('name', 'like', '%' . $s . '%'))
            ->orderBy('category_id')->orderBy('sort_order')->orderBy('name')->get();

        return ToolResult::success(['count' => $produkte->count(), 'products' => $produkte->map(fn ($p) => Darstellung::product($p))->all()]);
    }
}
