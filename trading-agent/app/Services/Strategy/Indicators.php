<?php

namespace App\Services\Strategy;

/**
 * Pure-PHP technical indicators. The maths here is simple enough (Wilder
 * smoothing, means, extremes) that a separate Python/TA-Lib service would add
 * a network hop for no accuracy gain — revisit only if the strategy starts
 * needing exotic studies.
 *
 * Every method takes an oldest-first list of values.
 */
class Indicators
{
    /**
     * Wilder's RSI. Returns null when there are fewer than period+1 closes.
     *
     * @param  array<int, float|int>  $closes
     */
    public static function rsi(array $closes, int $period = 14): ?float
    {
        $closes = array_values(array_map('floatval', $closes));
        $count = count($closes);

        if ($period < 1 || $count < $period + 1) {
            return null;
        }

        $gain = 0.0;
        $loss = 0.0;

        // Seed with the simple average of the first `period` changes.
        for ($i = 1; $i <= $period; $i++) {
            $change = $closes[$i] - $closes[$i - 1];
            $gain += max($change, 0.0);
            $loss += max(-$change, 0.0);
        }

        $avgGain = $gain / $period;
        $avgLoss = $loss / $period;

        // Then smooth across the remainder.
        for ($i = $period + 1; $i < $count; $i++) {
            $change = $closes[$i] - $closes[$i - 1];
            $avgGain = (($avgGain * ($period - 1)) + max($change, 0.0)) / $period;
            $avgLoss = (($avgLoss * ($period - 1)) + max(-$change, 0.0)) / $period;
        }

        if ($avgLoss == 0.0) {
            return $avgGain == 0.0 ? 50.0 : 100.0;
        }

        $rs = $avgGain / $avgLoss;

        return round(100 - (100 / (1 + $rs)), 2);
    }

    /**
     * Simple moving average of the last `period` values.
     *
     * @param  array<int, float|int>  $values
     */
    public static function sma(array $values, int $period): ?float
    {
        $values = array_values(array_map('floatval', $values));

        if ($period < 1 || count($values) < $period) {
            return null;
        }

        $window = array_slice($values, -$period);

        return round(array_sum($window) / $period, 4);
    }

    /**
     * Average true range over the last `period` candles.
     *
     * @param  array<int, array{high: float|int, low: float|int, close: float|int}>  $candles
     */
    public static function atr(array $candles, int $period = 14): ?float
    {
        $candles = array_values($candles);

        if ($period < 1 || count($candles) < $period + 1) {
            return null;
        }

        $trueRanges = [];

        for ($i = 1; $i < count($candles); $i++) {
            $high = (float) $candles[$i]['high'];
            $low = (float) $candles[$i]['low'];
            $prevClose = (float) $candles[$i - 1]['close'];

            $trueRanges[] = max(
                $high - $low,
                abs($high - $prevClose),
                abs($low - $prevClose),
            );
        }

        return self::sma($trueRanges, $period);
    }

    /** @param array<int, float|int> $values */
    public static function mean(array $values): float
    {
        if ($values === []) {
            return 0.0;
        }

        return array_sum(array_map('floatval', $values)) / count($values);
    }
}
