<?php

namespace App\Services\Trading;

class OrderRequest
{
    public function __construct(
        public readonly string $symbol,
        public readonly string $instrumentKey,
        public readonly string $side,               // BUY | SELL
        public readonly int $quantity,
        public readonly ?float $price = null,       // null => market order
        public readonly ?string $orderType = null,
        public readonly ?string $product = null,
        public readonly ?string $validity = null,
        public readonly ?string $tag = null,
    ) {}

    /** Payload shape expected by Upstox POST /order/place. */
    public function toUpstoxPayload(): array
    {
        $orderType = $this->orderType ?: config('trading.order.order_type');

        return array_filter([
            'quantity' => $this->quantity,
            'product' => $this->product ?: config('trading.order.product'),
            'validity' => $this->validity ?: config('trading.order.validity'),
            'price' => $orderType === 'LIMIT' ? (float) $this->price : 0,
            'instrument_token' => $this->instrumentKey,
            'order_type' => $orderType,
            'transaction_type' => $this->side,
            'disclosed_quantity' => 0,
            'trigger_price' => 0,
            'is_amo' => false,
            'tag' => $this->tag,
        ], fn ($value) => $value !== null);
    }
}
