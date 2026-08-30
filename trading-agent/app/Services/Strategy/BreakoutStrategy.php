<?php

namespace App\Services\Strategy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Consolidation breakout with RSI and volume confirmation.
 *
 * Reading the series oldest-first, the last candle is the potential breakout
 * and the `consolidation_lookback` candles before it form the base. A signal
 * needs all three of:
 *
 *   1. a tight base — (high - low) / low within consolidation_max_range_percent
 *   2. a close beyond the base edge by breakout_buffer_percent
 *   3. breakout volume >= volume_multiplier x the base's average volume
 *
 * with RSI in a momentum-but-not-exhausted band. Stop sits just past the far
 * side of the base; target is reward_risk_ratio times the stop distance.
 */
class BreakoutStrategy
{
    /** @var array<string, mixed> */
    private array $params;

    public function __construct(array $params = [])
    {
        $this->params = array_merge(config('trading.strategy'), $params);
    }

    /**
     * @param  Collection<int, mixed>|array<int, mixed>  $candles  oldest-first
     */
    public function evaluate(string $symbol, Collection|array $candles): ?SignalCandidate
    {
        $candles = $this->normalise($candles);
        $lookback = (int) $this->params['consolidation_lookback'];
        $rsiPeriod = (int) $this->params['rsi_period'];

        // Need the base, the breakout candle, and enough history for RSI.
        $required = max($lookback + 1, $rsiPeriod + 1);

        if (count($candles) < $required) {
            return null;
        }

        $breakout = $candles[count($candles) - 1];
        $base = array_slice($candles, -($lookback + 1), $lookback);

        $rangeHigh = max(array_column($base, 'high'));
        $rangeLow = min(array_column($base, 'low'));

        if ($rangeLow <= 0) {
            return null;
        }

        $rangePercent = (($rangeHigh - $rangeLow) / $rangeLow) * 100;

        if ($rangePercent > (float) $this->params['consolidation_max_range_percent']) {
            return null;   // base is too wide to call it a consolidation
        }

        $direction = $this->breakoutDirection($breakout['close'], $rangeHigh, $rangeLow);

        if ($direction === null) {
            return null;
        }

        if ($direction === 'short' && ! $this->params['allow_shorts']) {
            return null;
        }

        $averageVolume = Indicators::mean(array_column($base, 'volume'));

        if ($averageVolume <= 0) {
            return null;
        }

        $volumeRatio = round($breakout['volume'] / $averageVolume, 2);

        if ($volumeRatio < (float) $this->params['volume_multiplier']) {
            return null;   // breakout without participation
        }

        $rsi = Indicators::rsi(array_column($candles, 'close'), $rsiPeriod);

        if ($rsi === null || ! $this->rsiConfirms($direction, $rsi)) {
            return null;
        }

        $entry = (float) $breakout['close'];
        $stop = $this->stopLoss($direction, $rangeHigh, $rangeLow);

        // A stop on the wrong side of entry means the base and the breakout
        // candle overlap in a way this strategy cannot size.
        if (($direction === 'long' && $stop >= $entry) || ($direction === 'short' && $stop <= $entry)) {
            return null;
        }

        $riskPerShare = abs($entry - $stop);
        $rewardRisk = (float) $this->params['reward_risk_ratio'];
        $target = $direction === 'long'
            ? $entry + ($riskPerShare * $rewardRisk)
            : $entry - ($riskPerShare * $rewardRisk);

        return new SignalCandidate(
            symbol: $symbol,
            direction: $direction,
            entryPrice: round($entry, 2),
            stopLoss: round($stop, 2),
            target: round($target, 2),
            confidence: $this->confidence($rangePercent, $volumeRatio, $rsi, $direction),
            rsi: $rsi,
            volumeRatio: $volumeRatio,
            rangeHigh: round($rangeHigh, 2),
            rangeLow: round($rangeLow, 2),
            generatedAt: $breakout['opened_at'],
            meta: [
                'range_percent' => round($rangePercent, 2),
                'average_base_volume' => round($averageVolume, 2),
                'breakout_volume' => $breakout['volume'],
                'risk_per_share' => round($riskPerShare, 2),
                'lookback' => $lookback,
            ],
        );
    }

    private function breakoutDirection(float $close, float $rangeHigh, float $rangeLow): ?string
    {
        $buffer = (float) $this->params['breakout_buffer_percent'] / 100;

        if ($close > $rangeHigh * (1 + $buffer)) {
            return 'long';
        }

        if ($close < $rangeLow * (1 - $buffer)) {
            return 'short';
        }

        return null;
    }

    private function rsiConfirms(string $direction, float $rsi): bool
    {
        return $direction === 'long'
            ? $rsi >= (float) $this->params['rsi_long_min'] && $rsi <= (float) $this->params['rsi_long_max']
            : $rsi <= (float) $this->params['rsi_short_max'] && $rsi >= (float) $this->params['rsi_short_min'];
    }

    private function stopLoss(string $direction, float $rangeHigh, float $rangeLow): float
    {
        $buffer = (float) $this->params['stop_buffer_percent'] / 100;

        return $direction === 'long'
            ? $rangeLow * (1 - $buffer)
            : $rangeHigh * (1 + $buffer);
    }

    /**
     * Blend of the three confirmations, each scaled to 0-1 and weighted:
     * volume surge (40%), base tightness (30%), RSI position in band (30%).
     */
    private function confidence(float $rangePercent, float $volumeRatio, float $rsi, string $direction): float
    {
        $required = (float) $this->params['volume_multiplier'];
        // 1x the requirement scores 0.5, 2x the requirement scores 1.0.
        $volumeScore = min(1.0, ($volumeRatio / max($required, 0.01)) / 2);

        $maxRange = (float) $this->params['consolidation_max_range_percent'];
        $tightnessScore = max(0.0, 1 - ($rangePercent / max($maxRange, 0.01)));

        $rsiScore = $this->rsiScore($direction, $rsi);

        $confidence = ($volumeScore * 0.4) + ($tightnessScore * 0.3) + ($rsiScore * 0.3);

        return round(max(0.0, min(1.0, $confidence)), 3);
    }

    /** 1.0 at the centre of the accepted RSI band, tapering to 0 at its edges. */
    private function rsiScore(string $direction, float $rsi): float
    {
        [$min, $max] = $direction === 'long'
            ? [(float) $this->params['rsi_long_min'], (float) $this->params['rsi_long_max']]
            : [(float) $this->params['rsi_short_min'], (float) $this->params['rsi_short_max']];

        if ($max <= $min) {
            return 0.5;
        }

        $centre = ($min + $max) / 2;
        $halfWidth = ($max - $min) / 2;

        return max(0.0, 1 - (abs($rsi - $centre) / $halfWidth));
    }

    /**
     * Accepts Candle models, arrays or objects and returns plain arrays.
     *
     * @return array<int, array{opened_at: CarbonImmutable, open: float, high: float, low: float, close: float, volume: int}>
     */
    private function normalise(Collection|array $candles): array
    {
        $candles = $candles instanceof Collection ? $candles->all() : $candles;

        return array_values(array_map(function ($candle): array {
            $row = is_array($candle) ? $candle : (array) $candle->toArray();

            return [
                'opened_at' => CarbonImmutable::parse($row['opened_at']),
                'open' => (float) $row['open'],
                'high' => (float) $row['high'],
                'low' => (float) $row['low'],
                'close' => (float) $row['close'],
                'volume' => (int) $row['volume'],
            ];
        }, $candles));
    }
}
