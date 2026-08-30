<?php

namespace Tests\Unit;

use App\Services\Strategy\BreakoutStrategy;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class BreakoutStrategyTest extends TestCase
{
    /**
     * A tight base of 20 candles oscillating between 100 and 100.5, then one
     * breakout candle. Callers override the breakout close/volume to exercise
     * each confirmation independently.
     *
     * @return array<int, array<string, mixed>>
     */
    private function series(float $breakoutClose = 103.0, int $breakoutVolume = 3000, float $baseWidth = 0.5): array
    {
        $start = CarbonImmutable::parse('2026-02-02 09:15:00');
        $candles = [];

        for ($i = 0; $i < 20; $i++) {
            $close = $i % 2 === 0 ? 100.0 : 100.0 + $baseWidth;

            $candles[] = [
                'opened_at' => $start->addMinutes(15 * $i),
                'open' => 100.0,
                'high' => 100.0 + $baseWidth,
                'low' => 100.0,
                'close' => $close,
                'volume' => 1000,
            ];
        }

        $candles[] = [
            'opened_at' => $start->addMinutes(15 * 20),
            'open' => 100.5,
            'high' => $breakoutClose + 0.2,
            'low' => 100.4,
            'close' => $breakoutClose,
            'volume' => $breakoutVolume,
        ];

        return $candles;
    }

    public function test_it_signals_a_long_breakout_with_volume_and_rsi_confirmation(): void
    {
        $signal = (new BreakoutStrategy)->evaluate('RELIANCE', $this->series());

        $this->assertNotNull($signal);
        $this->assertSame('long', $signal->direction);
        $this->assertSame('RELIANCE', $signal->symbol);
        $this->assertSame(103.0, $signal->entryPrice);

        // Stop sits 0.2% below the base low, target is 2R from entry.
        $this->assertSame(99.8, $signal->stopLoss);
        $this->assertEqualsWithDelta(103.0 + (2 * (103.0 - 99.8)), $signal->target, 0.01);

        $this->assertSame(3.0, $signal->volumeRatio);
        $this->assertGreaterThan(55, $signal->rsi);
        $this->assertLessThan(78, $signal->rsi);
        $this->assertGreaterThan(0, $signal->confidence);
        $this->assertLessThanOrEqual(1, $signal->confidence);
    }

    public function test_it_ignores_a_breakout_without_a_volume_surge(): void
    {
        // 1.2x the base average, below the 1.5x requirement.
        $this->assertNull((new BreakoutStrategy)->evaluate('RELIANCE', $this->series(breakoutVolume: 1200)));
    }

    public function test_it_ignores_a_close_that_stays_inside_the_base(): void
    {
        $this->assertNull((new BreakoutStrategy)->evaluate('RELIANCE', $this->series(breakoutClose: 100.4)));
    }

    public function test_it_ignores_a_base_that_is_too_wide_to_be_a_consolidation(): void
    {
        // A 10-point base on a 100 stock is a 10% range, well past the 3% cap.
        $this->assertNull((new BreakoutStrategy)->evaluate('RELIANCE', $this->series(breakoutClose: 115.0, baseWidth: 10.0)));
    }

    public function test_it_ignores_an_overbought_breakout(): void
    {
        // A huge gap pushes RSI past rsi_long_max.
        $signal = (new BreakoutStrategy)->evaluate('RELIANCE', $this->series(breakoutClose: 130.0));

        $this->assertNull($signal);
    }

    public function test_it_returns_nothing_without_enough_candles(): void
    {
        $candles = array_slice($this->series(), -5);

        $this->assertNull((new BreakoutStrategy)->evaluate('RELIANCE', $candles));
    }

    public function test_short_signals_are_suppressed_unless_enabled(): void
    {
        $candles = $this->series();
        $breakdown = end($candles);
        $breakdown['close'] = 97.0;
        $breakdown['low'] = 96.8;
        $candles[count($candles) - 1] = $breakdown;

        config()->set('trading.strategy.allow_shorts', false);
        $this->assertNull((new BreakoutStrategy)->evaluate('RELIANCE', $candles));

        config()->set('trading.strategy.allow_shorts', true);
        $signal = (new BreakoutStrategy)->evaluate('RELIANCE', $candles);

        $this->assertNotNull($signal);
        $this->assertSame('short', $signal->direction);
        $this->assertGreaterThan($signal->entryPrice, $signal->stopLoss);
        $this->assertLessThan($signal->entryPrice, $signal->target);
    }

    public function test_parameters_can_be_overridden_per_instance(): void
    {
        $strict = new BreakoutStrategy(['volume_multiplier' => 5.0]);

        $this->assertNull($strict->evaluate('RELIANCE', $this->series()));
    }
}
