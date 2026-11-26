<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Category;

class CategoryDeleteTool extends WebshopTool
{
    protected array $sideEffects = ['deletes'];

    public function getName(): string { return 'webshop.categories.DELETE'; }

    public function getDescription(): string
    {
        return 'DELETE /webshop/categories - Löscht eine Kategorie. Pflicht: category_id. Nur wenn sie leer ist – '
            . 'Produkte vorher umhängen (webshop.products.PUT category_id).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['category_id' => ['type' => 'integer']], 'required' => ['category_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $c = $this->owned(Category::class, $teamId, $args['category_id'] ?? 0);

        if ($c->products()->exists()) {
            return ToolResult::error('Die Kategorie enthält noch Produkte.', 'NOT_EMPTY');
        }

        $c->delete();

        return ToolResult::success(['deleted' => true, 'category_id' => $c->id]);
    }
}
