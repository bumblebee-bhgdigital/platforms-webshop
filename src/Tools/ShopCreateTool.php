<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Tools\Concerns\PflegtShop;

class ShopCreateTool extends WebshopTool
{
    use PflegtShop;

    protected array $sideEffects = ['creates'];

    public function getName(): string { return 'webshop.shops.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/shops - Legt eine Aktion (geschlossener Shop) an, Status draft. Pflicht: name, first_day. '
            . 'Bestellschluss entweder fest (order_deadline_at) oder relativ (deadline_days_before + deadline_time); ohne '
            . 'Angabe schließt der Shop zu Beginn des ersten Aktionstags. Lieferzeiten danach mit webshop.slots.bulk.POST.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => $this->shopProperties(), 'required' => ['name', 'first_day']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $data = $this->validate($args, $this->shopRules(true));
        unset($data['status']);

        $shop = DB::transaction(function () use ($data, $teamId) {
            $shop = new Shop($this->shopAttributes($data, null, $teamId));
            $shop->team_id = $teamId;
            $this->pruefeZeitraum($shop);
            $shop->save();

            return $shop;
        });

        return ToolResult::success(Darstellung::shop($shop->fresh()), ['created' => true]);
    }
}
