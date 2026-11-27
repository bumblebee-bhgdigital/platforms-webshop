<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Platform\Webshop\Models\Shop;

/**
 * Startseite des Moduls: die Aktionen des Teams.
 *
 * Anlegen und Pflegen laufen über die MCP-Werkzeuge (webshop.*), die
 * Pflegeoberfläche folgt. Ein Klick auf eine Aktion öffnet den Betrieb
 * (Bestellungen, Produktion, Lieferliste).
 */
class Dashboard extends Component
{
    #[Computed]
    public function shops(): Collection
    {
        return Shop::query()
            ->withCount(['slots', 'products', 'stands', 'accessCodes',
                'orders as confirmed_orders_count' => fn ($q) => $q->where('status', \Platform\Webshop\Enums\OrderStatus::Confirmed->value)])
            ->orderByDesc('first_day')
            ->get();
    }

    public function render()
    {
        return view('webshop::livewire.dashboard')->layout('platform::layouts.app');
    }
}
