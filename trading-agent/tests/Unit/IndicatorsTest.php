<?php

namespace Tests\Unit;

use App\Services\Strategy\Indicators;
use PHPUnit\Framework\TestCase;

class IndicatorsTest extends TestCase
{
    public function test_rsi_returns_null_without_enough_history(): void
    {
        $this->assertNull(Indicators::rsi([10, 11, 12], 14));
    }

    public function test_rsi_is_100_when_every_close_rises(): void
    {
        $closes = range(100, 120);

        $this->assertSame(100.0, Indicators::rsi($closes, 14));
    }

    public function test_rsi_is_0_when_every_close_falls(): void
    {
        $closes = array_reverse(range(100, 120));

        $this->assertSame(0.0, Indicators::rsi($closes, 14));
    }

    public function test_rsi_matches_a_hand_computed_wilder_value(): void
    {
        // period 2: seed avg gain 0.5 / avg loss 0.25, then smooth a +1 move
        // => avgGain 0.75, avgLoss 0.125, RS 6, RSI = 100 - 100/7 = 85.71
        $this->assertSame(85.71, Indicators::rsi([10, 11, 10.5, 11.5], 2));
    }

    public function test_rsi_of_a_flat_series_is_neutral(): void
    {
        $this->assertSame(50.0, Indicators::rsi(array_fill(0, 20, 100), 14));
    }

    public function test_sma_averages_the_trailing_window(): void
    {
        $this->assertSame(4.0, Indicators::sma([1, 2, 3, 4, 5], 3));
        $this->assertNull(Indicators::sma([1, 2], 3));
    }

    public function test_atr_needs_one_more_candle_than_its_period(): void
    {
        $candles = array_map(
            fn (int $i) => ['high' => 100 + $i, 'low' => 98 + $i, 'close' => 99 + $i],
            range(0, 3),
        );

        $this->assertNull(Indicators::atr($candles, 5));
        $this->assertIsFloat(Indicators::atr($candles, 3));
    }

    public function test_mean_handles_an_empty_list(): void
    {
        $this->assertSame(0.0, Indicators::mean([]));
        $this->assertSame(2.0, Indicators::mean([1, 2, 3]));
    }
}
