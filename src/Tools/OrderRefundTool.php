<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Services\OrderCanceller;
use Platform\Webshop\Support\Money;
use Platform\Webshop\Tools\Concerns\FindetBestellung;

class OrderRefundTool extends WebshopTool
{
    use FindetBestellung;

    protected array $sideEffects = ['updates', 'refunds_payment'];

    public function getName(): string { return 'webshop.order.refund.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/order/refund - Offenen Rest einer STORNIERTEN Bestellung über Mollie erstatten, '
            . 'z. B. nachdem die Erstattung beim Storno gescheitert ist. Pflicht: order.';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'order' => ['type' => ['string', 'integer']],
        ], 'required' => ['order']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $order = $this->bestellung($teamId, $args['order'] ?? '');

        // Teilerstattungen bezahlter Bestellungen gibt es bewusst nicht: Dann
        // stünde eine Bestellung als bestätigt in der Lieferliste, deren Geld
        // weg ist.
        if ($order->status !== OrderStatus::Cancelled) {
            return ToolResult::error('Erstattet wird nur, was storniert ist. Erst webshop.order.cancel.POST.', 'NOT_CANCELLED');
        }

        $r = app(OrderCanceller::class)->refundRest($order, 'Erstattung nachgeholt', auth()->id());

        return ToolResult::success([
            'order'    => $order->number,
            'refund'   => $r['status'],
            'refunded' => Money::toEuro($r['amount_cents']),
        ]);
    }
}
