<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\Shop;

/**
 * Bestellungen – die operative Sicht, wie „Veranstaltungen“ in PausePlus:
 * Aktionen, für die Bestellungen eingegangen sind. Ein Klick öffnet
 * Bestellungen, Produktion und Lieferliste. Eingerichtet wird woanders
 * (Verwaltung → Aktionen).
 */
class Operations extends Component
{
    /** upcoming | past | all – nach dem letzten Aktionstag */
    #[Url(as: 'zeit')]
    public string $timeFilter = 'upcoming';

    /** Dieselbe Bedingung wie die Zahl am Menüpunkt: Stornos zählen nicht. */
    public static function mitBestellungen()
    {
        return Shop::query()->whereHas('orders', fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value));
    }

    #[Computed]
    public function shops(): Collection
    {
        $q = self::mitBestellungen()
            ->withCount([
                'orders as paid_count'    => fn ($q) => $q->where('status', OrderStatus::Confirmed->value),
                'orders as pending_count' => fn ($q) => $q->where('status', OrderStatus::Pending->value),
            ])
            ->with(['slots' => fn ($q) => $q->where('is_active', true)->orderBy('date')->orderBy('time_from')]);

        match ($this->timeFilter) {
            'past'  => $q->whereDate('last_day', '<', today())->orderByDesc('first_day'),
            'all'   => $q->orderByDesc('first_day'),
            default => $q->whereDate('last_day', '>=', today())->orderBy('first_day'),
        };

        return $q->get();
    }

    public function render()
    {
        return view('webshop::livewire.operations')->layout('platform::layouts.app');
    }
}
