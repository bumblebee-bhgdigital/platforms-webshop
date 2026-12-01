<?php

namespace Platform\Webshop\Tests\Feature;

use Platform\Webshop\Enums\OrderStatus;
use Platform\Webshop\Models\Order;
use Platform\Webshop\Models\Refund;
use Platform\Webshop\Services\Betrieb\Umsatz;
use Platform\Webshop\Services\OrderPlacer;
use Platform\Webshop\Tests\Support\HeraShop;
use Platform\Webshop\Tests\TestCase;

/**
 * Umsatz für Dashboard und Umsatzseite: bezahlt, nicht storniert, nach
 * Zahlungstag, abzüglich Teilerstattungen.
 */
class UmsatzTest extends TestCase
{
    use HeraShop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->heraBereit();
    }

    /** Eine Bestellung über 41,50 € (siehe HeraShop::eingabe). */
    private function bestellung(string $status, ?string $bezahlt): Order
    {
        $o = app(OrderPlacer::class)->place($this->shop, $this->eingabe());
        $o->update(['status' => $status, 'paid_at' => $bezahlt]);

        return $o;
    }

    private function erstattet(Order $o, int $cents): void
    {
        Refund::create(['order_id' => $o->id, 'source' => Refund::SOURCE_EXTERNAL, 'amount_cents' => $cents, 'status' => 'refunded']);
    }

    public function test_zaehlt_bezahlte_nach_zahlungstag_und_zieht_teilerstattung_ab(): void
    {
        $nov = $this->bestellung(OrderStatus::Confirmed->value, '2026-11-10 12:00:00');
        $okt = $this->bestellung(OrderStatus::Confirmed->value, '2026-10-05 09:00:00');
        $this->erstattet($okt, 1000);

        $storno = $this->bestellung(OrderStatus::Cancelled->value, '2026-11-12 10:00:00');
        $this->erstattet($storno, 4150);

        $this->bestellung(OrderStatus::Pending->value, null);

        $jahr = Umsatz::fuer(1, '2026-01-01', '2026-12-31');
        $s    = $jahr->summen();

        $this->assertSame(4150 + 3150, $s->revenue, 'Storno zählt nicht, Teilerstattung wird abgezogen');
        $this->assertSame(2, $s->orders);
        $this->assertSame(3650, $s->average);
        $this->assertSame(4150, $s->refunded, 'Erstattung des Stornos steht getrennt');
        $this->assertSame([4150, 1], [$s->pending, $s->pending_orders]);
        $this->assertSame('2026-11', $s->best_month);

        $monate = $jahr->monate();
        $this->assertCount(12, $monate, 'lückenlos');
        $this->assertSame(3150, $monate['2026-10']->revenue);
        $this->assertSame(4150, $monate['2026-11']->revenue);
        $this->assertSame(0, $monate['2026-03']->revenue);

        $nurNovember = Umsatz::fuer(1, '2026-11-01', '2026-11-30')->summen();
        $this->assertSame(4150, $nurNovember->revenue);
    }

    public function test_mwst_und_aktionen(): void
    {
        $this->bestellung(OrderStatus::Confirmed->value, '2026-11-10 12:00:00');

        $u = Umsatz::fuer(1, '2026-11-01', '2026-11-30');

        $saetze = $u->steuersaetze();
        $this->assertSame(4150, $saetze->sum('gross'));
        foreach ($saetze as $s) {
            $this->assertSame($s->gross, $s->net + $s->vat);
        }

        $aktionen = $u->aktionen();
        $this->assertCount(1, $aktionen);
        $this->assertSame(['HERA 2027', 1, 4150], [$aktionen[0]->name, $aktionen[0]->orders, $aktionen[0]->revenue]);
    }

    public function test_fremdes_team_zaehlt_nicht(): void
    {
        $this->bestellung(OrderStatus::Confirmed->value, '2026-11-10 12:00:00');

        $this->assertSame(0, Umsatz::fuer(2, '2026-01-01', '2026-12-31')->summen()->revenue);
    }
}
