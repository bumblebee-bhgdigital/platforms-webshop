<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Services\ProductWriter;
use Platform\Webshop\Tools\Concerns\PflegtProdukt;

class ProductBulkCreateTool extends WebshopTool
{
    use PflegtProdukt;

    protected array $sideEffects = ['creates'];

    public function getName(): string { return 'webshop.products.bulk.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/products/bulk - Legt viele Produkte an, z. B. aus der Artikelliste des Kunden. '
            . 'products=[{name, price, tax_rate, category?, variants?, allergen_codes?, ...}] (Felder wie webshop.products.POST; '
            . 'category als Name legt fehlende Kategorien an). Optional shop: die angelegten Produkte gleich ins Sortiment dieser Aktion. '
            . 'Zeilen werden einzeln geprüft; fehlerhafte stehen in failed, der Rest wird angelegt.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'products' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => $this->productProperties(), 'required' => ['name', 'price', 'tax_rate']]],
            'shop'     => self::SHOP_PARAM,
        ], 'required' => ['products']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $this->validate($args, ['products' => 'required|array|min:1|max:500']);

        $shop    = ! empty($args['shop']) ? $this->shop($teamId, $args['shop']) : null;
        $writer  = app(ProductWriter::class);
        $created = [];
        $failed  = [];
        $sort    = $shop ? (int) DB::table('webshop_shop_products')->where('shop_id', $shop->id)->max('sort_order') : 0;

        foreach (array_values($args['products']) as $i => $row) {
            try {
                $r = $writer->save($teamId, $row);
                $p = $r['product'];

                if ($shop) {
                    $shop->products()->syncWithoutDetaching([$p->id => ['sort_order' => ++$sort, 'is_active' => true]]);
                }

                $created[] = array_filter([
                    'index'             => $i,
                    'id'                => $p->id,
                    'name'              => $p->name,
                    'variants'          => $p->variants->pluck('name')->all() ?: null,
                    'unknown_allergens' => $r['unknown_allergens'] ?: null,
                    'unknown_additives' => $r['unknown_additives'] ?: null,
                ], fn ($v) => $v !== null);
            } catch (\Throwable $e) {
                $failed[] = ['index' => $i, 'name' => $row['name'] ?? null, 'error' => $e->getMessage()];
            }
        }

        return ToolResult::success([
            'created_count' => count($created),
            'failed_count'  => count($failed),
            'created'       => $created,
            'failed'        => $failed,
        ]);
    }
}
