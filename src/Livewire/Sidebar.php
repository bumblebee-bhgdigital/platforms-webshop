<?php

namespace Platform\Webshop\Livewire;

use Livewire\Attributes\Computed;
use Livewire\Component;
use Platform\Webshop\Enums\ShopStatus;
use Platform\Webshop\Models\Shop;

/**
 * Modul-Sidebar. Das Plattform-Layout bindet sie über den Alias
 * "webshop.sidebar" ein, sobald die Klasse existiert.
 */
class Sidebar extends Component
{
    /**
     * Aktionen, die laufen oder geplant sind – die Zahl an „Aktionen“, wie
     * an „Veranstaltungen“ in PausePlus.
     *
     * Geschlossen zählt mit, solange der letzte Aktionstag nicht vorbei ist:
     * Nach dem Bestellschluss wird noch geliefert. Archiviertes nie.
     */
    #[Computed]
    public function aktionenCount(): int
    {
        return Shop::query()
            ->whereIn('status', [
                ShopStatus::Draft->value,
                ShopStatus::Announced->value,
                ShopStatus::Open->value,
                ShopStatus::Closed->value,
            ])
            ->where(fn ($q) => $q->whereNull('last_day')->orWhereDate('last_day', '>=', today()))
            ->count();
    }

    /**
     * Kommende Aktionen mit Bestellungen – die Zahl an „Bestellungen“, wie
     * an „Veranstaltungen“ in PausePlus. Dieselbe Bedingung wie die Liste,
     * sonst nennt der Menüpunkt mehr, als die Liste danach zeigt.
     */
    #[Computed]
    public function operationsCount(): int
    {
        return Operations::mitBestellungen()->whereDate('last_day', '>=', today())->count();
    }

    /** Wie in PausePlus: ab 100 nur noch „99+“. */
    public function badge(int $n): string
    {
        return $n > 99 ? '99+' : (string) $n;
    }

    public function render()
    {
        return view('webshop::livewire.sidebar');
    }
}
