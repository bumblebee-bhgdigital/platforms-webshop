<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Platform\Webshop\Livewire\Concerns\NutztWerkzeuge;
use Platform\Webshop\Models\Shop;

/**
 * Alle Aktionen des Teams, mit „Neue Aktion“. Ein Klick öffnet den Betrieb
 * (Bestellungen, Produktion, Lieferliste).
 */
class ShopList extends Component
{
    use NutztWerkzeuge;

    public bool $showCreate = false;

    public string $newName = '';

    public string $newFirstDay = '';

    public string $newLastDay = '';

    public string $newDeadline = '';

    /** Vom Dashboard: „Aktion anlegen“ öffnet gleich das Formular. */
    public function mount(): void
    {
        $this->showCreate = request()->boolean('neu');
    }

    public function create()
    {
        if (trim($this->newName) === '' || $this->newFirstDay === '' || $this->newDeadline === '') {
            $this->addError('create', 'Name, erster Aktionstag und Bestellschluss sind Pflicht.');

            return null;
        }

        $r = $this->werkzeug('webshop.shops.POST', [
            'name'              => trim($this->newName),
            'first_day'         => $this->newFirstDay,
            'last_day'          => $this->newLastDay ?: $this->newFirstDay,
            'order_deadline_at' => str_replace('T', ' ', $this->newDeadline),
        ], 'create');

        if ($r === null) {
            return null;
        }

        return $this->redirectRoute('webshop.shops.setup', ['shop' => $r['id']], navigate: true);
    }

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
        return view('webshop::livewire.shop-list')->layout('platform::layouts.app');
    }
}
