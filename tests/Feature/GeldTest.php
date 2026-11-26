<?php

namespace Platform\Webshop\Tests\Feature;

use InvalidArgumentException;
use Platform\Webshop\Models\Stand;
use Platform\Webshop\Support\Money;
use Platform\Webshop\Tests\TestCase;

class GeldTest extends TestCase
{
    public function test_eurobetraege_in_allen_schreibweisen(): void
    {
        $this->assertSame(350, Money::toCents('3,50'));
        $this->assertSame(350, Money::toCents('3,50 €'));
        $this->assertSame(350, Money::toCents(3.5));
        $this->assertSame(123450, Money::toCents('1.234,50'));
        $this->assertSame(29, Money::toCents(0.29)); // 0.29 * 100 = 28.999… – rundet, schneidet nicht ab
    }

    public function test_unsinn_wird_abgewiesen(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Money::toCents('drei Euro');
    }

    public function test_standnummern_sortieren_natuerlich(): void
    {
        $nummern = ['A10', 'B1', 'a2', '10', '9', 'Foyer 3'];
        usort($nummern, fn ($a, $b) => strcmp(Stand::sortKey($a), Stand::sortKey($b)));

        $this->assertSame(['9', '10', 'a2', 'A10', 'B1', 'Foyer 3'], $nummern);
    }
}
