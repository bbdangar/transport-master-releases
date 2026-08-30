<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BrokerToken extends Model
{
    protected $fillable = [
        'broker', 'access_token', 'refresh_token', 'user_identifier', 'expires_at',
    ];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function expiresSoon(int $minutes = 60): bool
    {
        return $this->expires_at !== null
            && $this->expires_at->isBefore(now()->addMinutes($minutes));
    }
}
