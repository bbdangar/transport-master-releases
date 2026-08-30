<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trade extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'signal_id', 'symbol', 'instrument_key', 'side', 'quantity', 'entry_price',
        'exit_price', 'stop_loss', 'target', 'pnl', 'status', 'broker_order_id',
        'exit_order_id', 'exit_reason', 'is_paper', 'placed_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'placed_at' => 'datetime',
            'closed_at' => 'datetime',
            'is_paper' => 'boolean',
            'quantity' => 'integer',
            'entry_price' => 'float',
            'exit_price' => 'float',
            'stop_loss' => 'float',
            'target' => 'float',
            'pnl' => 'float',
        ];
    }

    public function signal(): BelongsTo
    {
        return $this->belongsTo(Signal::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(OrderAuditLog::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_OPEN]);
    }

    /** Mark-to-market P&L for a still-open position at the given price. */
    public function unrealisedPnl(float $lastPrice): float
    {
        if ($this->entry_price === null) {
            return 0.0;
        }

        $direction = $this->side === 'BUY' ? 1 : -1;

        return round(($lastPrice - $this->entry_price) * $this->quantity * $direction, 2);
    }
}
