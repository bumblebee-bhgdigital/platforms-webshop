<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Tools\Concerns\PflegtShop;

class ShopUpdateTool extends WebshopTool
{
    use PflegtShop;

    protected array $sideEffects = ['updates'];

    public function getName(): string { return 'webshop.shops.PUT'; }

    public function getDescription(): string
    {
        return 'PUT /webshop/shops - Ändert eine Aktion. Pflicht: shop (uuid, id oder slug). Nur übergebene Felder ändern sich. '
            . 'status: draft (unsichtbar), announced (sichtbar, nicht bestellbar), open (bestellbar bis Bestellschluss), '
            . 'closed (sichtbar, nicht bestellbar), archived. open heißt in der Oberfläche „Veröffentlicht“ und setzt mindestens eine aktive Lieferzeit und ein aktives Produkt voraus.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => ['shop' => self::SHOP_PARAM]
            + $this->shopProperties()
            + ['status' => ['type' => 'string', 'enum' => ShopStatus::values()]], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);
        $data = $this->validate($args, $this->shopRules(false));

        DB::transaction(function () use ($shop, $data, $teamId) {
            $shop->fill($this->shopAttributes($data, $shop, $teamId));
            $this->pruefeZeitraum($shop);

            if ($shop->isDirty('status') && $shop->status === ShopStatus::Open) {
                $this->pruefeOeffnen($shop);
            }

            $shop->save();
        });

        return ToolResult::success(Darstellung::shop($shop->fresh()), ['updated' => true]);
    }

    private function pruefeOeffnen($shop): void
    {
        if (! $shop->slots()->where('is_active', true)->exists()) {
            throw new \InvalidArgumentException('Ohne aktive Lieferzeit kann die Aktion nicht veröffentlicht werden.');
        }

        if (! $shop->products()->wherePivot('is_active', true)->where('webshop_products.is_active', true)->exists()) {
            throw new \InvalidArgumentException('Ohne aktives Produkt im Sortiment kann die Aktion nicht veröffentlicht werden.');
        }
    }
}
