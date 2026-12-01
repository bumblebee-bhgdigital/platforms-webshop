<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Exceptions\OrderException;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Services\Betrieb\Auswertung;
use Platform\Webshop\Services\Betrieb\Export;
use Platform\Webshop\Services\OrderCanceller;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Betrieb einer Aktion: Bestellungen, Produktionsliste, Lieferliste.
 *
 * Alles läuft über den Team-Scope (BelongsToTeam): Eine fremde Shop- oder
 * Bestell-ID ergibt 404, nicht die fremde Ressource. Die Shop-ID ist
 * gesperrt, damit niemand sie im Browser umschreibt.
 */
class ShopOrders extends Component
{
    #[Locked]
    public int $shopId;

    /** bestellungen | produktion | lieferliste */
    #[Url(as: 'ansicht')]
    public string $ansicht = 'bestellungen';

    /**
     * '' = alle, sonst ein Bestellstatus – oder 'rechnung' für bezahlte
     * Bestellungen über der Rechnungsgrenze. Wie in PausePlus stehen
     * standardmäßig alle da; Stornos treten in der Liste zurück.
     */
    #[Url(as: 'status')]
    public string $status = '';

    #[Url(as: 'slot')]
    public string $lieferzeit = '';

    #[Url(as: 'q')]
    public string $search = '';

    /** Geöffnete Bestellung (Detail-Modal). */
    #[Locked]
    public ?int $openOrderId = null;

    public bool $showDetail = false;

    public bool $showCancel = false;

    public string $cancelReason = '';

    public bool $cancelRefund = true;

    public function mount(int $shop): void
    {
        $this->shopId = Shop::findOrFail($shop)->id;

        if (! in_array($this->ansicht, ['bestellungen', 'produktion', 'lieferliste'], true)) {
            $this->ansicht = 'bestellungen';
        }

        // Vom Dashboard: ?bestellung=ID öffnet sie gleich. Unbekannt oder aus
        // einer anderen Aktion – dann eben die Liste.
        if ($id = request()->integer('bestellung')) {
            if (Order::query()->where('shop_id', $this->shopId)->whereKey($id)->exists()) {
                $this->openDetail($id);
            }
        }
    }

    #[Computed]
    public function shop(): Shop
    {
        return Shop::findOrFail($this->shopId);
    }

    /** Kommt aus dem Browser – nur bekannte Ansichten zulassen. */
    public function updatedAnsicht(): void
    {
        if (! in_array($this->ansicht, ['bestellungen', 'produktion', 'lieferliste'], true)) {
            $this->ansicht = 'bestellungen';
        }
    }

    /**
     * Bestellungen je Lieferzeit – wie die Buchungen je Pause in PausePlus.
     *
     * Eine Bestellung mit zwei Lieferzeiten steht in beiden Karten, jeweils
     * mit dem, was zu DIESER Zeit kommt. Lieferzeiten ohne Bestellung stehen
     * trotzdem da (sofern aktiv), damit man sieht, dass sie leer sind.
     * Gruppiert über die Slot-ID; ist der Slot gelöscht, über das, was in
     * der Lieferung eingefroren ist.
     *
     * @return list<array{key:string, title:string, rows:list<array>, count:int, sum:int}>
     */
    #[Computed]
    public function gruppen(): array
    {
        $shop  = $this->shop;
        $multi = $shop->isMultiDay();
        $titel = fn ($date, string $label) => ($multi ? $date->locale('de')->isoFormat('dd, D. MMM') . ' · ' : '') . $label;

        $q = Order::query()
            ->where('shop_id', $this->shopId)
            ->with(['deliveries.items', 'payment'])
            ->orderBy('created_at');

        if ($this->status === 'rechnung') {
            $q->where('status', OrderStatus::Confirmed->value)->where('needs_invoice', true);
        } elseif ($this->status !== '' && in_array($this->status, OrderStatus::values(), true)) {
            $q->where('status', $this->status);
        }

        if (($s = trim($this->search)) !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $s) . '%';
            $q->where(fn ($w) => $w->where('number', 'like', $like)
                ->orWhere('company', 'like', $like)
                ->orWhere('contact_name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('stand_number', 'like', $like));
        }

        $gruppen = [];

        foreach ($shop->slots()->where('is_active', true)->orderBy('date')->orderBy('time_from')->get() as $slot) {
            $gruppen['s' . $slot->id] = [
                'key'   => 's' . $slot->id,
                'sort'  => $slot->date->format('Y-m-d') . substr((string) $slot->time_from, 0, 5),
                'title' => $titel($slot->date, $slot->displayLabel()),
                'rows'  => [], 'count' => 0, 'sum' => 0,
            ];
        }

        foreach ($q->get() as $order) {
            foreach ($order->deliveries as $d) {
                $k = $d->slot_id ? 's' . $d->slot_id : 'x' . Auswertung::slotKey($d);

                $gruppen[$k] ??= [
                    'key'   => $k,
                    'sort'  => $d->date->format('Y-m-d') . substr((string) $d->time_from, 0, 5),
                    'title' => $titel($d->date, $d->label),
                    'rows'  => [], 'count' => 0, 'sum' => 0,
                ];

                $gruppen[$k]['rows'][] = ['order' => $order, 'delivery' => $d];

                // Wie „ohne Stornos“ in PausePlus: Storniertes steht in der
                // Liste, zählt aber nicht mit.
                if ($order->status !== OrderStatus::Cancelled) {
                    $gruppen[$k]['count']++;
                    $gruppen[$k]['sum'] += $d->subtotal_cents;
                }
            }
        }

        usort($gruppen, fn ($a, $b) => strcmp($a['sort'], $b['sort']));

        return array_values($gruppen);
    }

    /** Kennzahlen: bezahlte Bestellungen und Umsatz, offene, stornierte, Rechnung nötig. */
    #[Computed]
    public function stats(): array
    {
        $base = Order::query()->where('shop_id', $this->shopId);

        return [
            'confirmed'     => (clone $base)->where('status', OrderStatus::Confirmed->value)->count(),
            'revenue_cents' => (int) (clone $base)->where('status', OrderStatus::Confirmed->value)->sum('total_cents'),
            'pending'       => (clone $base)->where('status', OrderStatus::Pending->value)->count(),
            'cancelled'     => (clone $base)->where('status', OrderStatus::Cancelled->value)->count(),
            'needs_invoice' => (clone $base)->where('status', OrderStatus::Confirmed->value)->where('needs_invoice', true)->count(),
            'deliveries'    => \Platform\Webshop\Models\OrderDelivery::query()
                ->whereIn('order_id', (clone $base)->where('status', OrderStatus::Confirmed->value)->select('id'))
                ->count(),
            'slots'         => $this->shop->slots()->where('is_active', true)->count(),
        ];
    }

    #[Computed]
    public function slots(): array
    {
        return Auswertung::lieferzeiten($this->shop);
    }

    #[Computed]
    public function production(): array
    {
        return Auswertung::produktion($this->shop);
    }

    #[Computed]
    public function deliveryList(): array
    {
        return Auswertung::lieferliste($this->shop, $this->lieferzeit !== '' ? $this->lieferzeit : null);
    }

    #[Computed]
    public function openOrder(): ?Order
    {
        return $this->openOrderId
            ? Order::query()
                ->where('shop_id', $this->shopId)
                ->with(['deliveries.items', 'payment', 'refunds', 'stand'])
                ->find($this->openOrderId)
            : null;
    }

    public function openDetail(int $id): void
    {
        $this->openOrderId = Order::query()->where('shop_id', $this->shopId)->findOrFail($id)->id;
        $this->showDetail  = true;
        $this->showCancel  = false;
        unset($this->openOrder);
    }

    public function askCancel(): void
    {
        $this->cancelReason = '';
        $this->cancelRefund = true;
        $this->showCancel   = true;
    }

    public function cancel(): void
    {
        $this->validate(['cancelReason' => 'nullable|string|max:500']);

        $order = $this->openOrder;
        abort_unless($order, 404);

        try {
            $r = app(OrderCanceller::class)->byTeam($order, trim($this->cancelReason) ?: null, auth()->id(), $this->cancelRefund);
        } catch (OrderException $e) {
            $this->addError('cancel', $e->getMessage());

            return;
        }

        $this->showCancel = false;
        unset($this->openOrder, $this->stats, $this->gruppen, $this->production, $this->deliveryList);

        session()->flash('webshop.flash', match ($r['refund']) {
            'refunded'     => "Storniert, {$this->euro($r['refund_cents'])} erstattet.",
            'failed'       => 'Storniert – aber die Erstattung ist gescheitert. Bitte unten erneut versuchen oder im Mollie-Dashboard prüfen.',
            'skipped'      => 'Storniert, ohne Erstattung.',
            'no_key'       => 'Storniert – kein Mollie-Schlüssel, bitte von Hand erstatten.',
            default        => 'Storniert.',
        });
    }

    public function retryRefund(): void
    {
        $order = $this->openOrder;
        abort_unless($order && $order->status === OrderStatus::Cancelled, 404);

        $r = app(OrderCanceller::class)->refundRest($order, 'Erstattung nachgeholt', auth()->id());
        unset($this->openOrder);

        session()->flash('webshop.flash', match ($r['status']) {
            'refunded'     => "{$this->euro($r['amount_cents'])} erstattet.",
            'nothing_open' => 'Es ist nichts mehr offen.',
            'failed'       => 'Erstattung erneut gescheitert. Bitte im Mollie-Dashboard prüfen.',
            default        => 'Keine Erstattung möglich (' . $r['status'] . ').',
        });
    }

    public function downloadCsv(string $was): StreamedResponse
    {
        $shop = $this->shop;
        $name = Str::slug($shop->name) . '-' . $was . '-' . now()->format('Y-m-d') . '.csv';

        $csv = match ($was) {
            'produktion'  => Export::produktion($shop),
            'lieferliste' => Export::lieferliste($shop, $this->lieferzeit !== '' ? $this->lieferzeit : null),
            default       => Export::bestellungen($shop),
        };

        return response()->streamDownload(fn () => print($csv), $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function euro(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }

    public function render()
    {
        return view('webshop::livewire.shop-orders')->layout('platform::layouts.app');
    }
}
