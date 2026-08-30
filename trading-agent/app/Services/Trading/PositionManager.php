<?php

namespace App\Services\Trading;

use App\Exceptions\BrokerException;
use App\Models\Trade;
use App\Services\Risk\RiskManager;
use App\Services\Upstox\MarketDataService;
use App\Services\Upstox\OrderService;
use Illuminate\Support\Facades\Log;

/**
 * Watches open positions: exits on stop/target, squares off at the end of the
 * day, and trips the kill switch when the daily loss limit is breached.
 */
class PositionManager
{
    public function __construct(
        private readonly MarketDataService $marketData,
        private readonly OrderService $orders,
        private readonly RiskManager $risk,
    ) {}

    /**
     * Mark open positions to market and close any that hit their stop or
     * target. Returns a summary of what happened.
     *
     * @return array{checked: int, closed: int, pnl: float}
     */
    public function syncOpenPositions(): array
    {
        $open = Trade::open()->whereNotNull('entry_price')->get();

        if ($open->isEmpty()) {
            return ['checked' => 0, 'closed' => 0, 'pnl' => 0.0];
        }

        $prices = $this->lastPricesFor($open);
        $closed = 0;

        foreach ($open as $trade) {
            $price = $prices[$trade->symbol] ?? null;

            if ($price === null) {
                continue;
            }

            $reason = $this->exitReason($trade, $price);

            if ($reason !== null && $this->close($trade, $price, $reason)) {
                $closed++;
            }
        }

        // Re-price after the exits so the limit sees current state.
        if ($this->risk->dailyLossBreached($prices)) {
            $this->risk->disableAutoTrading(RiskManager::REASON_DAILY_LOSS);
            Log::warning('Daily loss limit breached — auto-trading disabled.');
        }

        return [
            'checked' => $open->count(),
            'closed' => $closed,
            'pnl' => $this->risk->dailyPnl($prices),
        ];
    }

    /**
     * Square off everything that is still open — used by the EOD job so no
     * intraday position is carried overnight.
     *
     * @return int number of positions closed
     */
    public function closeAll(string $reason = 'eod_squareoff'): int
    {
        $open = Trade::open()->get();

        if ($open->isEmpty()) {
            return 0;
        }

        $prices = $this->lastPricesFor($open);
        $closed = 0;

        foreach ($open as $trade) {
            $price = $prices[$trade->symbol] ?? $trade->entry_price;

            if ($price === null) {
                continue;
            }

            if ($this->close($trade, (float) $price, $reason)) {
                $closed++;
            }
        }

        return $closed;
    }

    /** Place the exit order and settle the trade row. */
    public function close(Trade $trade, float $price, string $reason): bool
    {
        $exitSide = $trade->side === 'BUY' ? 'SELL' : 'BUY';

        $request = new OrderRequest(
            symbol: $trade->symbol,
            instrumentKey: (string) $trade->instrument_key,
            side: $exitSide,
            quantity: $trade->quantity,
            price: $price,
            tag: 'exit-'.$trade->id,
        );

        try {
            $result = $this->orders->place($request, $trade);
        } catch (BrokerException $e) {
            Log::error('Exit order failed', [
                'trade_id' => $trade->id,
                'symbol' => $trade->symbol,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        $trade->update([
            'exit_order_id' => $result['order_id'],
            'exit_price' => $price,
            'exit_reason' => $reason,
            'pnl' => $trade->unrealisedPnl($price),
            'status' => Trade::STATUS_CLOSED,
            'closed_at' => now(),
        ]);

        return true;
    }

    /** stop_hit / target_hit, or null while the position is still running. */
    public function exitReason(Trade $trade, float $price): ?string
    {
        if ($trade->side === 'BUY') {
            if ($trade->stop_loss !== null && $price <= $trade->stop_loss) {
                return 'stop_hit';
            }

            if ($trade->target !== null && $price >= $trade->target) {
                return 'target_hit';
            }

            return null;
        }

        if ($trade->stop_loss !== null && $price >= $trade->stop_loss) {
            return 'stop_hit';
        }

        if ($trade->target !== null && $price <= $trade->target) {
            return 'target_hit';
        }

        return null;
    }

    /**
     * @param  iterable<Trade>  $trades
     * @return array<string, float> keyed by symbol
     */
    public function lastPricesFor(iterable $trades): array
    {
        $keysBySymbol = [];

        foreach ($trades as $trade) {
            if ($trade->instrument_key) {
                $keysBySymbol[$trade->symbol] = $trade->instrument_key;
            }
        }

        if ($keysBySymbol === []) {
            return [];
        }

        try {
            $byKey = $this->marketData->lastTradedPrices(array_values($keysBySymbol));
        } catch (BrokerException $e) {
            Log::error('Quote fetch failed while syncing positions', ['error' => $e->getMessage()]);

            return [];
        }

        $prices = [];

        foreach ($keysBySymbol as $symbol => $key) {
            if (isset($byKey[$key])) {
                $prices[$symbol] = $byKey[$key];
            }
        }

        return $prices;
    }
}
