<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Category;

class CategoryBulkCreateTool extends WebshopTool
{
    protected array $sideEffects = ['creates'];

    public function getName(): string { return 'webshop.categories.bulk.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/categories/bulk - Legt Kategorien an (auch nur eine). categories=[{name, description?, sort_order?}]. '
            . 'Gibt es den Namen schon, wird er übersprungen. Reihenfolge ohne sort_order = Reihenfolge der Liste.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'categories' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'name' => ['type' => 'string'], 'description' => ['type' => 'string'], 'sort_order' => ['type' => 'integer'],
            ], 'required' => ['name']]],
        ], 'required' => ['categories']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $this->validate($args, ['categories' => 'required|array|min:1|max:200', 'categories.*.name' => 'required|string|max:255']);

        $sort    = (int) Category::withoutGlobalScope('team')->where('team_id', $teamId)->max('sort_order');
        $created = [];
        $skipped = [];

        foreach ($args['categories'] as $row) {
            $name = trim($row['name']);

            if (Category::withoutGlobalScope('team')->where('team_id', $teamId)->where('name', $name)->exists()) {
                $skipped[] = $name;
                continue;
            }

            $c = new Category(['name' => $name, 'description' => $row['description'] ?? null, 'sort_order' => $row['sort_order'] ?? ++$sort]);
            $c->team_id = $teamId;
            $c->save();
            $created[] = ['id' => $c->id, 'name' => $c->name];
        }

        return ToolResult::success(['created_count' => count($created), 'created' => $created, 'skipped' => $skipped]);
    }
}
