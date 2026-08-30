<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderAuditLog extends Model
{
    protected $fillable = [
        'trade_id', 'symbol', 'broker', 'action', 'is_paper',
        'successful', 'message', 'request', 'response',
    ];

    protected function casts(): array
    {
        return [
            'is_paper' => 'boolean',
            'successful' => 'boolean',
            'request' => 'array',
            'response' => 'array',
        ];
    }

    public function trade(): BelongsTo
    {
        return $this->belongsTo(Trade::class);
    }
}
