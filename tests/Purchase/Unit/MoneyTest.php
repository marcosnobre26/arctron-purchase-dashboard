<?php

declare(strict_types=1);

namespace App\Tests\Purchase\Unit;

use App\Purchase\Domain\ValueObject\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testPlus(): void
    {
        $sum = Money::fromCents(1000)->plus(Money::fromCents(2000));

        $this->assertSame(3000, $sum->cents());
    }

    public function testMinus(): void
    {
        $difference = Money::fromCents(3000)->minus(Money::fromCents(2000));

        $this->assertSame(1000, $difference->cents());
    }

    public function testMultipliedBy(): void
    {
        $result = Money::fromCents(1000)->multipliedBy(3);

        $this->assertSame(3000, $result->cents());
    }

    public function testDecimalStringsSumExactly(): void
    {
        $a = Money::fromDecimalString('0.1');
        $b = Money::fromDecimalString('0.2');

        $this->assertSame('0.30', $a->plus($b)->toDecimalString());
        $this->assertSame(30, $a->plus($b)->cents());
    }

    public function testFromDecimalString(): void
    {
        $this->assertSame(123456, Money::fromDecimalString('1234.56')->cents());
        $this->assertSame('1234.56', Money::fromDecimalString('1234.56')->toDecimalString());
    }

    public function testZero(): void
    {
        $this->assertSame(0, Money::zero()->cents());
        $this->assertSame('0.00', Money::zero()->toDecimalString());
    }

    public function testNegative(): void
    {
        $this->assertTrue(Money::zero()->minus(Money::fromCents(100))->isNegative());
        $this->assertFalse(Money::fromCents(100)->isNegative());
    }
}
