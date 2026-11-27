<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Support\Darstellung;

class OrderGetTool extends WebshopTool
{
    protected bool $readOnly = true;

    public function getName(): string { return 'webshop.order.GET'; }

    public function getDescription(): string
    {
        return 'GET /webshop/order - Eine Bestellung mit Lieferungen, Positionen, Steuern und Zahlung. Pflicht: order '
            . '(Bestellnummer wie WS-2027-00001, uuid oder id).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'order' => ['type' => ['string', 'integer'], 'description' => 'Bestellnummer, uuid oder id.'],
        ], 'required' => ['order']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $ref = (string) ($args['order'] ?? '');

        $order = Order::withoutGlobalScope('team')
            ->where('team_id', $teamId)
            ->where(function ($q) use ($ref) {
                $q->where('number', $ref)->orWhere('uuid', $ref);

                if (ctype_digit($ref)) {
                    $q->orWhere('id', (int) $ref);
                }
            })
            ->with([
                'deliveries' => fn ($q) => $q->withoutGlobalScope('team')->with(['items' => fn ($i) => $i->withoutGlobalScope('team')]),
                'payment'    => fn ($q) => $q->withoutGlobalScope('team'),
                'refunds'    => fn ($q) => $q->withoutGlobalScope('team'),
            ])
            ->firstOrFail();

        return ToolResult::success(Darstellung::order($order, true));
    }
}
