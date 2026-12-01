<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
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
    use WithPagination;

    #[Locked]
    public int $shopId;

    /** bestellungen | produktion | lieferliste */
    #[Url(as: 'ansicht')]
    public string $ansicht = 'bestellungen';

    #[Url(as: 'status')]
    public string $status = 'confirmed';

    #[Url(as: 'slot')]
    public string $lieferzeit = '';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'rechnung')]
    public bool $onlyInvoice = false;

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

        // Vom Dashboard: ?bestellung=ID öffnet sie gleich. Unbekannt oder aus
        // einer anderen Aktion – dann eben die Liste.
        if ($id = request()->integer('bestellung')) {
            if (Order::query()->where('shop_id', $this->shopId)->whereKey($id)->exists()) {
                $this->openDetail($id);
            }
        }
    }

    public function updating($name): void
    {
        if (in_array($name, ['status', 'lieferzeit', 'search', 'onlyInvoice'], true)) {
            $this->resetPage();
        }
    }

    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        $q = Order::query()
            ->where('shop_id', $this->shopId)
            ->with(['deliveries', 'payment'])
            ->orderByDesc('id');

        if ($this->status !== '' && in_array($this->status, OrderStatus::values(), true)) {
            $q->where('status', $this->status);
        }

        if ($this->onlyInvoice) {
            $q->where('needs_invoice', true);
        }

        if ($this->lieferzeit !== '') {
            [$date, $time, $label] = array_pad(explode('|', $this->lieferzeit, 3), 3, null);
            $q->whereHas('deliveries', fn ($d) => $d->whereDate('date', $date)->where('time_from', 'like', $time . '%')->where('label', $label));
        }

        if (($s = trim($this->search)) !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $s) . '%';
            $q->where(fn ($w) => $w->where('number', 'like', $like)
                ->orWhere('company', 'like', $like)
                ->orWhere('contact_name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('stand_number', 'like', $like));
        }

        return $q->paginate(50);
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
        unset($this->openOrder, $this->stats, $this->orders, $this->production, $this->deliveryList);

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
