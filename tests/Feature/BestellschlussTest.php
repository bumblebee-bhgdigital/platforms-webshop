<?php

namespace Platform\Webshop\Tests\Feature;

use Illuminate\Support\Carbon;
use Platform\Webshop\Models\Shop;
use Platform\Webshop\Tests\TestCase;

/**
 * Wann darf bestellt werden?
 *
 * Referenz HERA 2027: Messe Sonntag 31.01.2027, Bestellschluss Montag
 * 25.01.2027 um 23:59 – fest vereinbart, nicht "5 Tage vorher" (das wäre der
 * Dienstag gewesen).
 */
class BestellschlussTest extends TestCase
{
    private function hera(array $attrs = []): Shop
    {
        $shop = new Shop($attrs + [
            'name'              => 'HERA 2027',
            'slug'              => 'hera-2027',
            'status'            => 'open',
            'first_day'         => '2027-01-31',
            'last_day'          => '2027-01-31',
            'deadline_mode'     => Shop::DEADLINE_FIXED,
            'order_deadline_at' => '2027-01-25 23:59',
        ]);
        $shop->team_id = 1;
        $shop->save();

        return $shop->fresh();
    }

    public function test_bestellschluss_gilt_minutengenau_einschliesslich(): void
    {
        $shop = $this->hera();

        $this->assertTrue($shop->isOrderable(Carbon::parse('2027-01-25 23:59:40')));
        $this->assertSame('deadline_passed', $shop->orderBlocker(Carbon::parse('2027-01-26 00:00:00')));
    }

    public function test_relativer_bestellschluss_rechnet_vom_ersten_aktionstag(): void
    {
        $shop = $this->hera([
            'deadline_mode'        => Shop::DEADLINE_RELATIVE,
            'order_deadline_at'    => null,
            'deadline_days_before' => 6,
            'deadline_time'        => '23:59',
        ]);

        $this->assertSame('2027-01-25 23:59', $shop->orderDeadline()->format('Y-m-d H:i'));
    }

    public function test_ohne_frist_schliesst_der_shop_zu_beginn_des_ersten_tags(): void
    {
        // PausePlus kannte Termine ohne Frist, die noch am Abend selbst
        // bestellbar waren. Das darf hier nicht passieren.
        $shop = $this->hera(['order_deadline_at' => null]);

        $this->assertSame('2027-01-31 00:00', $shop->orderDeadline()->format('Y-m-d H:i'));
        $this->assertFalse($shop->isOrderable(Carbon::parse('2027-01-31 11:00')));
    }

    public function test_nur_geoeffnete_aktionen_nehmen_bestellungen_an(): void
    {
        foreach (['draft', 'announced', 'closed', 'archived'] as $status) {
            $this->assertSame("status_{$status}", $this->hera(['status' => $status, 'slug' => $status])->orderBlocker());
        }
    }

    public function test_storno_durch_den_kunden_ist_vorgabemaessig_aus(): void
    {
        $shop = $this->hera();
        $this->assertFalse($shop->isCancellableByCustomer());

        $shop->update(['cancellation_mode' => Shop::CANCELLATION_UNTIL_DEADLINE]);
        $this->assertTrue($shop->isCancellableByCustomer(Carbon::parse('2027-01-25 23:59:00')));
        $this->assertFalse($shop->isCancellableByCustomer(Carbon::parse('2027-01-26 08:00')));
    }
}
