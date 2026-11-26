<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Support\Money;

class ShopProductsUpdateTool extends WebshopTool
{
    protected array $sideEffects = ['updates'];

    public function getName(): string { return 'webshop.shops.products.PUT'; }

    public function getDescription(): string
    {
        return 'PUT /webshop/shops/products - Legt das Sortiment einer Aktion fest. items=[{product_id, price?, max_quantity?, '
            . 'sort_order?, is_active?}]; price = abweichender Preis nur in dieser Aktion (Euro, null = Produktpreis). '
            . 'mode=merge (Vorgabe) ergänzt/ändert, mode=replace entfernt alle nicht genannten Produkte aus der Aktion. '
            . 'Reihenfolge ohne sort_order = Reihenfolge der Liste.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop'  => self::SHOP_PARAM,
            'mode'  => ['type' => 'string', 'enum' => ['merge', 'replace']],
            'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                'product_id'   => ['type' => 'integer'],
                'price'        => ['type' => ['number', 'string', 'null']],
                'max_quantity' => ['type' => ['integer', 'null']],
                'sort_order'   => ['type' => 'integer'],
                'is_active'    => ['type' => 'boolean'],
            ], 'required' => ['product_id']]],
        ], 'required' => ['shop', 'items']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);
        $this->validate($args, [
            'mode'                 => 'sometimes|in:merge,replace',
            'items'                => 'present|array|max:500',
            'items.*.product_id'   => 'required|integer',
            'items.*.max_quantity' => 'sometimes|nullable|integer|min:1',
            'items.*.sort_order'   => 'sometimes|integer|min:0',
            'items.*.is_active'    => 'sometimes|boolean',
        ]);

        $ids     = collect($args['items'])->pluck('product_id')->map(fn ($id) => (int) $id)->unique();
        $eigene  = Product::withoutGlobalScope('team')->where('team_id', $teamId)->whereIn('id', $ids)->pluck('id');
        $fremde  = $ids->diff($eigene)->values();

        if ($fremde->isNotEmpty()) {
            return ToolResult::error('Produkte nicht gefunden (oder gehören nicht zum Team): ' . $fremde->implode(', '), 'NOT_FOUND');
        }

        DB::transaction(function () use ($shop, $args) {
            $zeilen = [];

            foreach (array_values($args['items']) as $i => $item) {
                $zeilen[(int) $item['product_id']] = [
                    'price_cents'  => isset($item['price']) && $item['price'] !== '' ? Money::toCents($item['price']) : null,
                    'max_quantity' => $item['max_quantity'] ?? null,
                    'sort_order'   => $item['sort_order'] ?? $i,
                    'is_active'    => $item['is_active'] ?? true,
                ];
            }

            ($args['mode'] ?? 'merge') === 'replace'
                ? $shop->products()->sync($zeilen)
                : $shop->products()->syncWithoutDetaching($zeilen);
        });

        return ToolResult::success(Darstellung::shop($shop->fresh()->load(['slots', 'products']), true)['products']);
    }
}
