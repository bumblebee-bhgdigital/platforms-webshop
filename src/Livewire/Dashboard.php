<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Platform\Webshop\Models\Shop;

/**
 * Startseite des Moduls: die Aktionen des Teams.
 *
 * Vorläufig nur lesend – Anlegen und Pflegen laufen in Etappe 1 über die
 * MCP-Werkzeuge (webshop.*), die Pflegeoberfläche folgt.
 */
class Dashboard extends Component
{
    #[Computed]
    public function shops(): Collection
    {
        return Shop::query()
            ->withCount(['slots', 'products', 'stands', 'accessCodes'])
            ->orderByDesc('first_day')
            ->get();
    }

    public function render()
    {
        return view('webshop::livewire.dashboard')->layout('platform::layouts.app');
    }
}
