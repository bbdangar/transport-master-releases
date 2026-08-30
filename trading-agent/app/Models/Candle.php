<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Candle extends Model
{
    protected $fillable = [
        'symbol', 'interval', 'opened_at', 'open', 'high', 'low', 'close', 'volume',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'open' => 'float',
            'high' => 'float',
            'low' => 'float',
            'close' => 'float',
            'volume' => 'integer',
        ];
    }
}
