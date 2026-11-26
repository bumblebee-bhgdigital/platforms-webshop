<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Category;

class CategoryListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.categories.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/categories - Listet die Produktkategorien des Teams mit Anzahl der Produkte.';
    }

    public function getSchema(): array { return ['type' => 'object', 'properties' => []]; }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $kategorien = Category::withoutGlobalScope('team')->where('team_id', $teamId)
            ->withCount('products')->orderBy('sort_order')->orderBy('name')->get();

        return ToolResult::success([
            'count'      => $kategorien->count(),
            'categories' => $kategorien->map(fn (Category $c) => [
                'id' => $c->id, 'name' => $c->name, 'description' => $c->description,
                'sort_order' => $c->sort_order, 'is_active' => $c->is_active, 'products_count' => $c->products_count,
            ])->all(),
        ]);
    }
}
