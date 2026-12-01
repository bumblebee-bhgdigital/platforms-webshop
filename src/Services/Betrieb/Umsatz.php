<?php

namespace Platform\Webshop\Services\Betrieb;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Platform\Webshop\Enums\OrderStatus;

/**
 * Umsatz eines Teams in einem Zeitraum – für Dashboard und Umsatzseite.
 *
 * Was zählt: bezahlte, nicht stornierte Bestellungen, nach dem Tag der
 * Zahlung (paid_at). Eine Bestellung für die HERA im Januar, bezahlt im
 * November, ist Novemberumsatz – so wie das Geld auf dem Konto ankommt.
 *
 * Abgezogen werden Teilerstattungen auf solche Bestellungen (im
 * Mollie-Dashboard ausgelöst). Stornierte Bestellungen zählen gar nicht;
 * was für sie erstattet wurde, steht getrennt als „Erstattet“.
 *
 * Alles in Cent; die Ansicht rechnet in Euro um.
 */
class Umsatz
{
    public function __construct(
        protected int $teamId,
        protected ?string $von,
        protected ?string $bis,
    ) {
    }

    public static function fuer(int $teamId, ?string $von, ?string $bis): self
    {
        return new self($teamId, $von ?: null, $bis ?: null);
    }

    /** Bezahlte, nicht stornierte Bestellungen im Zeitraum (nach Zahlungstag). */
    protected function bezahlt(): Builder
    {
        return DB::table('webshop_orders as o')
            ->where('o.team_id', $this->teamId)
            ->where('o.status', OrderStatus::Confirmed->value)
            ->whereNotNull('o.paid_at')
            ->when($this->von, fn ($q) => $q->where('o.paid_at', '>=', CarbonImmutable::parse($this->von)->startOfDay()))
            ->when($this->bis, fn ($q) => $q->where('o.paid_at', '<=', CarbonImmutable::parse($this->bis)->endOfDay()));
    }

    /** Teilerstattungen je Bestellung, nur für die gezählten Bestellungen. */
    protected function teilerstattungen(): Builder
    {
        return DB::table('webshop_refunds as r')
            ->where('r.team_id', $this->teamId)
            ->where('r.status', 'refunded')
            ->whereIn('r.order_id', $this->bezahlt()->select('o.id'))
            ->groupBy('r.order_id')
            ->selectRaw('r.order_id, SUM(r.amount_cents) as cents');
    }

    /**
     * @return object{revenue:int, orders:int, average:int, pending:int, pending_orders:int, refunded:int, best_month:?string, max_month:int}
     */
    public function summen(): object
    {
        $brutto  = (int) $this->bezahlt()->sum('o.total_cents');
        $anzahl  = (int) $this->bezahlt()->count();
        $abzug   = (int) DB::query()->fromSub($this->teilerstattungen(), 't')->sum('t.cents');
        $umsatz  = $brutto - $abzug;

        // Offen: angelegt im Zeitraum, Zahlung steht noch aus.
        $offen = DB::table('webshop_orders')
            ->where('team_id', $this->teamId)
            ->where('status', OrderStatus::Pending->value)
            ->when($this->von, fn ($q) => $q->where('created_at', '>=', CarbonImmutable::parse($this->von)->startOfDay()))
            ->when($this->bis, fn ($q) => $q->where('created_at', '<=', CarbonImmutable::parse($this->bis)->endOfDay()))
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total_cents), 0) as cents')
            ->first();

        // Erstattet für Stornos – nach dem Tag der Erstattung.
        $erstattet = (int) DB::table('webshop_refunds as r')
            ->join('webshop_orders as o', 'o.id', '=', 'r.order_id')
            ->where('r.team_id', $this->teamId)
            ->where('r.status', 'refunded')
            ->where('o.status', OrderStatus::Cancelled->value)
            ->when($this->von, fn ($q) => $q->where('r.updated_at', '>=', CarbonImmutable::parse($this->von)->startOfDay()))
            ->when($this->bis, fn ($q) => $q->where('r.updated_at', '<=', CarbonImmutable::parse($this->bis)->endOfDay()))
            ->sum('r.amount_cents');

        $monate = $this->monate();

        return (object) [
            'revenue'        => $umsatz,
            'orders'         => $anzahl,
            'average'        => $anzahl > 0 ? intdiv($umsatz, $anzahl) : 0,
            'pending'        => (int) $offen->cents,
            'pending_orders' => (int) $offen->n,
            'refunded'       => $erstattet,
            'best_month'     => $monate->filter(fn ($m) => $m->revenue > 0)->sortByDesc('revenue')->keys()->first(),
            'max_month'      => (int) $monate->max('revenue'),
        ];
    }

    /**
     * Umsatz je Monat, lückenlos über den Zeitraum.
     *
     * @return Collection<string, object{revenue:int, orders:int}> Schlüssel "YYYY-MM"
     */
    public function monate(): Collection
    {
        $abzug = $this->teilerstattungen()->pluck('cents', 'order_id');

        $zeilen = $this->bezahlt()->get(['o.id', 'o.paid_at', 'o.total_cents'])
            ->groupBy(fn ($o) => substr((string) $o->paid_at, 0, 7))
            ->map(fn ($g) => (object) [
                'revenue' => (int) $g->sum(fn ($o) => $o->total_cents - (int) ($abzug[$o->id] ?? 0)),
                'orders'  => $g->count(),
            ]);

        if (! $this->von || ! $this->bis) {
            return $zeilen->sortKeys();
        }

        $out    = collect();
        $cursor = CarbonImmutable::parse($this->von)->startOfMonth();
        $ende   = CarbonImmutable::parse($this->bis)->startOfMonth();

        while ($cursor->lte($ende)) {
            $ym = $cursor->format('Y-m');
            $out[$ym] = $zeilen[$ym] ?? (object) ['revenue' => 0, 'orders' => 0];
            $cursor = $cursor->addMonth();
        }

        return $out;
    }

    /**
     * Brutto, Netto und MwSt je Satz – aus den Positionen. Teilerstattungen
     * sind hier nicht verteilt; sie stehen in der Summe oben.
     *
     * @return Collection<int, object{tax_rate:float, gross:int, net:int, vat:int}>
     */
    public function steuersaetze(): Collection
    {
        return DB::table('webshop_order_items as i')
            ->whereIn('i.order_id', $this->bezahlt()->select('o.id'))
            ->groupBy('i.tax_rate')
            ->orderByDesc('i.tax_rate')
            ->selectRaw('i.tax_rate, SUM(i.line_total_cents) as gross')
            ->get()
            ->map(function ($r) {
                $satz  = (float) $r->tax_rate;
                $gross = (int) $r->gross;
                $net   = (int) round($gross / (1 + $satz / 100));

                return (object) ['tax_rate' => $satz, 'gross' => $gross, 'net' => $net, 'vat' => $gross - $net];
            });
    }

    /**
     * Umsatz je Aktion, größte zuerst.
     *
     * @return Collection<int, object{shop_id:int, name:string, first_day:?string, orders:int, revenue:int}>
     */
    public function aktionen(): Collection
    {
        $abzug = $this->teilerstattungen()->pluck('cents', 'order_id');

        return $this->bezahlt()
            ->join('webshop_shops as s', 's.id', '=', 'o.shop_id')
            ->get(['o.id', 'o.shop_id', 'o.total_cents', 's.name', 's.first_day'])
            ->groupBy('shop_id')
            ->map(fn ($g) => (object) [
                'shop_id'   => (int) $g->first()->shop_id,
                'name'      => $g->first()->name,
                'first_day' => $g->first()->first_day,
                'orders'    => $g->count(),
                'revenue'   => (int) $g->sum(fn ($o) => $o->total_cents - (int) ($abzug[$o->id] ?? 0)),
            ])
            ->sortByDesc('revenue')
            ->values();
    }
}
