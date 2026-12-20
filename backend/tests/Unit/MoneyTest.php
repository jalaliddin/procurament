<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_multiply_rounds_half_up_without_float_errors(): void
    {
        $this->assertSame('0.30', Money::multiply('0.1', '3'));
        $this->assertSame('12345678.91', Money::multiply('1.000', '12345678.905'));
        $this->assertSame('8500000.00', Money::multiply('2.5', '3400000'));
        $this->assertSame('33.33', Money::multiply('0.333', '100.10'));
    }

    public function test_add_and_sub(): void
    {
        $this->assertSame('0.30', Money::add('0.10', '0.20'));
        $this->assertSame('-5.50', Money::sub('4.50', '10'));
        $this->assertSame('1.500', Money::sub('3', '1.5', Money::QUANTITY_SCALE));
    }

    public function test_compare_and_normalize(): void
    {
        $this->assertSame(0, Money::compare('1.0', '1.00'));
        $this->assertSame(1, Money::compare('1.001', '1'));
        $this->assertSame('1500000.50', Money::normalize('1 500 000,50'));
        $this->assertTrue(Money::isNegative('-0.01'));
        $this->assertSame('0.00', Money::round('-0.001', 2));
    }

    public function test_invalid_number_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::normalize('abc');
    }
}
