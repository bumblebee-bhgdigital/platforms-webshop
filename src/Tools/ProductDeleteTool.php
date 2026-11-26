<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Product;

class ProductDeleteTool extends WebshopTool
{
    protected array $sideEffects = ['deletes'];

    public function getName(): string { return 'webshop.products.DELETE'; }

    public function getDescription(): string
    {
        return 'DELETE /webshop/products - Löscht ein Produkt samt Sorten und Sortiment-Zuordnungen. Pflicht: product_id. '
            . 'Sobald es bestellt wurde, stattdessen mit webshop.products.PUT is_active=false aus dem Verkauf nehmen.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['product_id' => ['type' => 'integer']], 'required' => ['product_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $p = $this->owned(Product::class, $teamId, $args['product_id'] ?? 0);
        $p->delete();

        return ToolResult::success(['deleted' => true, 'product_id' => $p->id, 'name' => $p->name]);
    }
}
