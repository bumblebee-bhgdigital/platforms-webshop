<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Services\ProductWriter;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Tools\Concerns\PflegtProdukt;

class ProductUpdateTool extends WebshopTool
{
    use PflegtProdukt;

    protected array $sideEffects = ['updates'];

    public function getName(): string { return 'webshop.products.PUT'; }

    public function getDescription(): string
    {
        return 'PUT /webshop/products - Ändert ein Produkt. Pflicht: product_id. Nur übergebene Felder ändern sich; '
            . 'variants, allergen_codes und additive_codes ersetzen, wenn angegeben, die bisherigen vollständig. '
            . 'Preisänderungen wirken nicht auf bereits bezahlte Bestellungen.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['product_id' => ['type' => 'integer']] + $this->productProperties(), 'required' => ['product_id']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $produkt = $this->owned(Product::class, $teamId, $args['product_id'] ?? 0);
        unset($args['product_id']);

        $r = app(ProductWriter::class)->save($teamId, $args, $produkt);

        return ToolResult::success(Darstellung::product($r['product']) + [
            'unknown_allergens' => $r['unknown_allergens'],
            'unknown_additives' => $r['unknown_additives'],
        ], ['updated' => true]);
    }
}
