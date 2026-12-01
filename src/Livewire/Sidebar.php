<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Models\Shop;

/**
 * Modul-Sidebar. Das Plattform-Layout bindet sie über den Alias
 * "webshop.sidebar" ein, sobald die Klasse existiert.
 *
 * Die laufenden Aktionen stehen direkt hier, weil man in der Saison fast
 * nur in einer davon arbeitet. Archivierte bleiben draußen, die finden
 * sich über die Übersicht.
 */
class Sidebar extends Component
{
    #[Computed]
    public function shops(): Collection
    {
        return Shop::query()
            ->where('status', '!=', ShopStatus::Archived->value)
            ->orderByRaw('first_day is null')
            ->orderBy('first_day')
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'status']);
    }

    public function render()
    {
        return view('webshop::livewire.sidebar');
    }
}
