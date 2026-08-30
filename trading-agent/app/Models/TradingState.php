<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TradingState extends Model
{
    protected $fillable = [
        'auto_trading_enabled', 'disabled_reason', 'disabled_at', 'halted_for_date',
    ];

    protected function casts(): array
    {
        return [
            'auto_trading_enabled' => 'boolean',
            'disabled_at' => 'datetime',
            'halted_for_date' => 'date',
        ];
    }

    /** The single row that holds the kill switch, created on first access. */
    public static function current(): self
    {
        return static::firstOrCreate([], ['auto_trading_enabled' => true]);
    }
}
