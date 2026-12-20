<?php

namespace Tests\Unit;

use App\Services\Stock\StockText;
use PHPUnit\Framework\TestCase;

class StockTextTest extends TestCase
{
    public function test_cyrillic_lookalikes_and_case_normalize_equally(): void
    {
        $this->assertSame(StockText::tokens('Тонер НР 1010'), StockText::tokens('тонер hp 1010'));
        $this->assertSame(StockText::tokens('АВТОМАТ'), StockText::tokens('Автомат'));
    }

    public function test_tokens_split_letters_digits_and_drop_noise(): void
    {
        $this->assertSame(['abtomat', '63', 'kд', 'lp', 'ka', '25'], StockText::tokens('Автомат -63 6kд lP х-ка С 25А'));
    }

    public function test_scores(): void
    {
        $this->assertSame(1.0, StockText::score('Тонер НР 1010', 'Тонер HP 1010 (100 гр)'));
        $this->assertGreaterThanOrEqual(0.5, StockText::score('Автоматический выключатель 25А', 'Автомат -63 6kд lP х-ка С 25А'));
        $this->assertSame(0.0, StockText::score('Автоматический выключатель 25А', 'Анкерный болт М8х100'));
        $this->assertSame(1.0, StockText::score('72561', 'Вал зарядный для H P LJ 1005', '72561'));
        $this->assertSame(0.0, StockText::score('  ,, - ', 'Тонер HP 1010'));
    }

    public function test_code_is_normalized_like_the_query(): void
    {
        $this->assertSame(1.0, StockText::score('abc', 'Что-то другое', 'АВС'));
    }
}
