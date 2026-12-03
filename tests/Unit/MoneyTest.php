<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_formats_and_parses_cents(): void
    {
        $this->assertSame('12.34', Money::format(1234));
        $this->assertSame('1,234.50', Money::format(123450));
        $this->assertSame('1234.50', Money::plain(123450));
        $this->assertSame('0.00', Money::format(null));
        $this->assertSame(1999, Money::toCents('19.99'));
        $this->assertSame(10, Money::toCents(0.1));
    }
}
