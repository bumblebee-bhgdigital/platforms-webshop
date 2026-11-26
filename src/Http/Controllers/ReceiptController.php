<?php

namespace Platform\Webshop\Http\Controllers;

use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Services\Beleg;

/** Kaufbeleg als PDF – über einen signierten Link aus Mail und Rückkehrseite. */
class ReceiptController
{
    public function __invoke(string $uuid)
    {
        $order = Order::withoutGlobalScope('team')->where('uuid', $uuid)->with(['shop', 'deliveries.items', 'payment'])->first();

        abort_unless($order && $order->status === OrderStatus::Confirmed, 404);

        $beleg = Beleg::daten($order);
        $html  = view('webshop::pdf.receipt', ['order' => $order, 'beleg' => $beleg])->render();
        $pdf   = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4')->output();

        return response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $beleg['titel'] . '-' . $order->number . '.pdf"',
        ]);
    }
}
