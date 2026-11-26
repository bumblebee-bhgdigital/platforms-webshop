<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Support\Darstellung;
use Platform\Webshop\Support\Money;

class OrderListTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.orders.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/orders - Bestellungen einer Aktion, neueste zuerst. Pflicht: shop. Optional: status '
            . '(pending|confirmed|cancelled; Vorgabe: alle), slot_id, needs_invoice (bool, Bestellungen über der Rechnungsgrenze), '
            . 'search (Nummer, Firma, Name, E-Mail, Stand), limit (Vorgabe 50, max 500). Liefert auch Anzahl und Umsatz der bestätigten.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'shop'          => self::SHOP_PARAM,
            'status'        => ['type' => 'string', 'enum' => OrderStatus::values()],
            'slot_id'       => ['type' => 'integer'],
            'needs_invoice' => ['type' => 'boolean'],
            'search'        => ['type' => 'string'],
            'limit'         => ['type' => 'integer'],
        ], 'required' => ['shop']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $shop = $this->shop($teamId, $args['shop'] ?? null);
        $data = $this->validate($args, [
            'status'        => 'sometimes|in:' . implode(',', OrderStatus::values()),
            'slot_id'       => 'sometimes|integer',
            'needs_invoice' => 'sometimes|boolean',
            'search'        => 'sometimes|string|max:100',
            'limit'         => 'sometimes|integer|min:1|max:500',
        ]);

        $basis = Order::withoutGlobalScope('team')->where('team_id', $teamId)->where('shop_id', $shop->id);

        $orders = (clone $basis)
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when(isset($data['needs_invoice']), fn ($q) => $q->where('needs_invoice', (bool) $data['needs_invoice']))
            ->when($data['slot_id'] ?? null, fn ($q, $id) => $q->whereHas('deliveries', fn ($d) => $d->withoutGlobalScope('team')->where('slot_id', $id)))
            ->when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('number', 'like', "%{$s}%")->orWhere('company', 'like', "%{$s}%")
                ->orWhere('contact_name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")
                ->orWhere('stand_number', 'like', "%{$s}%")))
            ->with(['deliveries' => fn ($q) => $q->withoutGlobalScope('team')])
            ->latest('id')
            ->limit($data['limit'] ?? 50)
            ->get();

        $bestaetigt = (clone $basis)->where('status', OrderStatus::Confirmed->value);

        return ToolResult::success([
            'count'           => $orders->count(),
            'confirmed_count' => (clone $bestaetigt)->count(),
            'confirmed_total' => Money::toEuro((int) (clone $bestaetigt)->sum('total_cents')),
            'orders'          => $orders->map(fn ($o) => Darstellung::order($o))->all(),
        ]);
    }
}
