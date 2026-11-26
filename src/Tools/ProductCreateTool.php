<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Services\ProductWriter;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Tools\Concerns\PflegtProdukt;

class ProductCreateTool extends WebshopTool
{
    use PflegtProdukt;

    protected array $sideEffects = ['creates'];

    public function getName(): string { return 'webshop.products.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/products - Legt ein Produkt an. Pflicht: name, price (Euro brutto), tax_rate (7 oder 19). '
            . 'In einer Aktion verkäuflich erst nach webshop.shops.products.PUT. Mehrere auf einmal: webshop.products.bulk.POST.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => $this->productProperties(), 'required' => ['name', 'price', 'tax_rate']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $r = app(ProductWriter::class)->save($teamId, $args);

        return ToolResult::success(Darstellung::product($r['product']) + [
            'unknown_allergens' => $r['unknown_allergens'],
            'unknown_additives' => $r['unknown_additives'],
        ], ['created' => true]);
    }
}
