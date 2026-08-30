<?php

namespace App\Models;

use App\Services\Strategy\SignalCandidate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Signal extends Model
{
    public const STATUS_GENERATED = 'generated';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_EXECUTED = 'executed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'symbol', 'direction', 'entry_price', 'stop_loss', 'target', 'confidence',
        'rsi', 'volume_ratio', 'range_high', 'range_low', 'status', 'skip_reason',
        'generated_at', 'meta',
    ];

    protected function casts(): array
    {
        return [
            'generated_at' => 'datetime',
            'entry_price' => 'float',
            'stop_loss' => 'float',
            'target' => 'float',
            'confidence' => 'float',
            'rsi' => 'float',
            'volume_ratio' => 'float',
            'range_high' => 'float',
            'range_low' => 'float',
            'meta' => 'array',
        ];
    }

    public function trades(): HasMany
    {
        return $this->hasMany(Trade::class);
    }

    public function markSkipped(string $reason): void
    {
        $this->update(['status' => self::STATUS_SKIPPED, 'skip_reason' => $reason]);
    }

    public function isLong(): bool
    {
        return $this->direction === 'long';
    }

    /** Rebuild the strategy DTO so risk checks work off one shape. */
    public function toCandidate(): SignalCandidate
    {
        return new SignalCandidate(
            symbol: $this->symbol,
            direction: $this->direction,
            entryPrice: (float) $this->entry_price,
            stopLoss: (float) $this->stop_loss,
            target: (float) $this->target,
            confidence: (float) $this->confidence,
            rsi: $this->rsi,
            volumeRatio: $this->volume_ratio,
            rangeHigh: (float) $this->range_high,
            rangeLow: (float) $this->range_low,
            generatedAt: $this->generated_at,
            meta: $this->meta ?? [],
        );
    }
}
