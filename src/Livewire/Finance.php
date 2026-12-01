<?php

namespace Platform\Webshop\Livewire;

use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Services\Betrieb\Umsatz;
use Platform\Webshop\Support\Zeitraum;

/**
 * Umsatz – aufgebaut wie die Finanzen in PausePlus: Zeitraum-Leiste,
 * Kennzahlen, Monate als Balken, MwSt-Sätze, Umsatz je Aktion.
 *
 * Gerechnet wird in {@see Umsatz}: bezahlte, nicht stornierte Bestellungen
 * nach dem Tag der Zahlung.
 */
class Finance extends Component
{
    public string $dateFrom = '';

    public string $dateTo = '';

    public string $activePreset = 'year';

    /** @return array<string, string> */
    public static function presets(): array
    {
        return Zeitraum::beschriftungen() + [
            'last_12' => 'Letzte 12 Monate',
            'all'     => 'Gesamt',
        ];
    }

    public function mount(): void
    {
        $this->setPreset('year');
    }

    public function setPreset(string $preset): void
    {
        if (! array_key_exists($preset, self::presets())) {
            $preset = 'year';
        }

        $this->activePreset = $preset;

        [$this->dateFrom, $this->dateTo] = Zeitraum::spanne($preset) ?? match ($preset) {
            'last_12' => [now()->subMonths(11)->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            // Ab der ersten Zahlung bis heute: Umsatz entsteht beim Bezahlen,
            // in der Zukunft gibt es keinen.
            'all'     => [
                optional(Order::query()->whereNotNull('paid_at')->min('paid_at'), fn ($d) => substr((string) $d, 0, 10)) ?? now()->startOfYear()->toDateString(),
                now()->toDateString(),
            ],
        };

        $this->vergessen();
    }

    public function updatedDateFrom(): void
    {
        $this->activePreset = 'custom';
        $this->vergessen();
    }

    public function updatedDateTo(): void
    {
        $this->activePreset = 'custom';
        $this->vergessen();
    }

    protected function vergessen(): void
    {
        unset($this->umsatz, $this->totals, $this->monthlyRevenue, $this->taxBreakdown, $this->shopRevenue);
    }

    #[Computed]
    public function umsatz(): Umsatz
    {
        return Umsatz::fuer((int) auth()->user()->currentTeam->id, $this->dateFrom, $this->dateTo);
    }

    #[Computed]
    public function totals(): object
    {
        return $this->umsatz->summen();
    }

    #[Computed]
    public function monthlyRevenue(): Collection
    {
        return $this->umsatz->monate();
    }

    #[Computed]
    public function taxBreakdown(): Collection
    {
        return $this->umsatz->steuersaetze();
    }

    #[Computed]
    public function shopRevenue(): Collection
    {
        return $this->umsatz->aktionen();
    }

    public function render()
    {
        return view('webshop::livewire.finance')->layout('platform::layouts.app');
    }
}
