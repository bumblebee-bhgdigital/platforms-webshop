<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Product;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Services\Betrieb\Umsatz;

/**
 * Startseite des Moduls – aufgebaut wie das Dashboard in PausePlus:
 * Kennzahlen oben, darunter laufende Aktionen und neueste Bestellungen.
 */
class Dashboard extends Component
{
    protected function teamId(): int
    {
        return (int) auth()->user()->currentTeam->id;
    }

    #[Computed]
    public function stats(): object
    {
        $offen = Shop::query()->where('status', ShopStatus::Open->value)->get();

        $naechsterSchluss = $offen
            ->map(fn ($s) => $s->orderDeadline())
            ->filter(fn ($d) => $d && $d->isFuture())
            ->sort()
            ->first();

        $monat = Umsatz::fuer($this->teamId(), now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString())->summen();

        return (object) [
            'open_shops'     => $offen->count(),
            'next_deadline'  => $naechsterSchluss,
            'week_orders'    => Order::query()
                ->where('status', OrderStatus::Confirmed->value)
                ->where('paid_at', '>=', now()->subDays(7))
                ->count(),
            'pending_orders' => Order::query()->where('status', OrderStatus::Pending->value)->count(),
            'month_revenue'  => $monat->revenue,
            'active_items'   => Product::query()->where('is_active', true)->count(),
            'total_items'    => Product::query()->count(),
        ];
    }

    /** Was noch läuft oder kommt – Archiviertes nicht. */
    #[Computed]
    public function shops(): Collection
    {
        return Shop::query()
            ->whereIn('status', [ShopStatus::Draft->value, ShopStatus::Announced->value, ShopStatus::Open->value, ShopStatus::Closed->value])
            ->withCount(['orders as paid_count' => fn ($q) => $q->where('status', OrderStatus::Confirmed->value)])
            ->withSum(['orders as paid_sum' => fn ($q) => $q->where('status', OrderStatus::Confirmed->value)], 'total_cents')
            ->orderBy('first_day')
            ->limit(8)
            ->get();
    }

    #[Computed]
    public function recentOrders(): Collection
    {
        return Order::query()
            ->with('shop:id,name')
            ->latest()
            ->limit(8)
            ->get();
    }

    public function render()
    {
        return view('webshop::livewire.dashboard')->layout('platform::layouts.app');
    }
}
