<?php

namespace Platform\Webshop\Tools;

use Platform\Core\Contracts\ToolResult;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Services\OrderCanceller;
use Platform\Webshop\Support\Money;
use Platform\Webshop\Tools\Concerns\FindetBestellung;

class OrderCancelTool extends WebshopTool
{
    use FindetBestellung;

    protected array $sideEffects = ['updates', 'deletes', 'sends_email', 'refunds_payment'];

    public function getName(): string { return 'webshop.order.cancel.POST'; }

    public function getDescription(): string
    {
        return 'POST /webshop/order/cancel - Bestellung stornieren. Bezahlte werden über Mollie erstattet (nur der offene Rest) '
            . 'und der Kunde bekommt eine Storno-Mail. Pflicht: order (Nummer, uuid oder id). Optional: reason (steht in der Mail), '
            . 'refund (Vorgabe true; false = stornieren ohne Erstattung, z. B. wenn schon bar zurückgezahlt).';
    }

    public function getSchema(): array
    {
        return ['type' => 'object', 'properties' => [
            'order'  => ['type' => ['string', 'integer']],
            'reason' => ['type' => 'string', 'description' => 'Grund, steht in der Mail an den Kunden (du-Form).'],
            'refund' => ['type' => 'boolean'],
        ], 'required' => ['order']];
    }

    protected function handle(array $args, int $teamId): ToolResult
    {
        $data  = $this->validate($args, ['reason' => 'sometimes|nullable|string|max:500', 'refund' => 'sometimes|boolean']);
        $order = $this->bestellung($teamId, $args['order'] ?? '');

        try {
            $r = app(OrderCanceller::class)->byTeam($order, $data['reason'] ?? null, auth()->id(), $data['refund'] ?? true);
        } catch (OrderException $e) {
            return ToolResult::error($e->getMessage(), strtoupper($e->errorCode));
        }

        return ToolResult::success([
            'order'    => $order->number,
            'status'   => 'cancelled',
            'refund'   => $r['refund'],
            'refunded' => Money::toEuro($r['refund_cents']),
            'mail'     => $r['mail'],
            'hint'     => $r['refund'] === 'failed' ? 'Erstattung gescheitert – mit webshop.order.refund.POST erneut versuchen oder im Mollie-Dashboard prüfen.' : null,
        ]);
    }
}
