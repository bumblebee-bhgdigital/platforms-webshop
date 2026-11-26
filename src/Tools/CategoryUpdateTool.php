<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Category;

class CategoryUpdateTool extends WebshopTool
{
    protected array $sideEffects = ['updates'];

    public function getName(): string { return 'webshop.categories.PUT'; }

    public function getDescription(): string
    {
        return 'PUT /webshop/categories - Ändert eine Kategorie. Pflicht: category_id. Optional: name, description, sort_order, is_active.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'category_id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'description' => ['type' => ['string', 'null']],
            'sort_order' => ['type' => 'integer'], 'is_active' => ['type' => 'boolean'],
        ], 'required' => ['category_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $c = $this->owned(Category::class, $teamId, $args['category_id'] ?? 0);
        $c->update($this->validate($args, [
            'name' => 'sometimes|string|max:255', 'description' => 'sometimes|nullable|string',
            'sort_order' => 'sometimes|integer|min:0', 'is_active' => 'sometimes|boolean',
        ]));

        return ToolResult::success(['id' => $c->id, 'name' => $c->name, 'sort_order' => $c->sort_order, 'is_active' => $c->is_active]);
    }
}
