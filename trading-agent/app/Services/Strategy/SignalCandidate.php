<?php

namespace App\Services\Strategy;

use Carbon\CarbonInterface;

/**
 * A strategy hit, before any risk checks or persistence.
 */
class SignalCandidate
{
    public function __construct(
        public readonly string $symbol,
        public readonly string $direction,      // long | short
        public readonly float $entryPrice,
        public readonly float $stopLoss,
        public readonly float $target,
        public readonly float $confidence,
        public readonly ?float $rsi,
        public readonly ?float $volumeRatio,
        public readonly float $rangeHigh,
        public readonly float $rangeLow,
        public readonly CarbonInterface $generatedAt,
        public readonly array $meta = [],
    ) {}

    public function isLong(): bool
    {
        return $this->direction === 'long';
    }

    /** Rupee risk per share between entry and stop. */
    public function riskPerShare(): float
    {
        return round(abs($this->entryPrice - $this->stopLoss), 2);
    }

    public function toArray(): array
    {
        return [
            'symbol' => $this->symbol,
            'direction' => $this->direction,
            'entry_price' => $this->entryPrice,
            'stop_loss' => $this->stopLoss,
            'target' => $this->target,
            'confidence' => $this->confidence,
            'rsi' => $this->rsi,
            'volume_ratio' => $this->volumeRatio,
            'range_high' => $this->rangeHigh,
            'range_low' => $this->rangeLow,
            'generated_at' => $this->generatedAt,
            'meta' => $this->meta,
        ];
    }
}
