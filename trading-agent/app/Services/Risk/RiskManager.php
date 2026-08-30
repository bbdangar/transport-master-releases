<?php

namespace App\Services\Risk;

use App\Models\Trade;
use App\Models\TradingState;
use App\Services\Strategy\SignalCandidate;
use App\Support\MarketClock;

/**
 * Every safety rail lives here: the kill switch, the daily loss limit, the
 * concurrency and position-size caps. Nothing places an order without first
 * getting an allow() out of check().
 */
class RiskManager
{
    public const REASON_KILL_SWITCH = 'auto_trading_disabled';

    public const REASON_MARKET_CLOSED = 'market_closed';

    public const REASON_MAX_CONCURRENT = 'max_concurrent_positions';

    public const REASON_DAILY_LOSS = 'max_daily_loss_breached';

    public const REASON_DUPLICATE = 'position_already_open';

    public const REASON_LOW_CONFIDENCE = 'confidence_below_minimum';

    public const REASON_SIZE_ZERO = 'position_size_rounds_to_zero';

    public function __construct(private readonly MarketClock $clock) {}

    /** Gate a specific candidate through every rail, cheapest check first. */
    public function check(SignalCandidate $candidate): RiskDecision
    {
        if (! $this->autoTradingEnabled()) {
            return RiskDecision::block(self::REASON_KILL_SWITCH);
        }

        if (! $this->clock->acceptsNewEntries()) {
            return RiskDecision::block(self::REASON_MARKET_CLOSED);
        }

        if ($candidate->confidence < (float) config('trading.strategy.min_confidence')) {
            return RiskDecision::block(self::REASON_LOW_CONFIDENCE);
        }

        if ($this->dailyLossBreached()) {
            $this->disableAutoTrading(self::REASON_DAILY_LOSS);

            return RiskDecision::block(self::REASON_DAILY_LOSS);
        }

        if ($this->openPositionCount() >= (int) config('trading.risk.max_concurrent_positions')) {
            return RiskDecision::block(self::REASON_MAX_CONCURRENT);
        }

        if ($this->hasOpenPosition($candidate->symbol)) {
            return RiskDecision::block(self::REASON_DUPLICATE);
        }

        if ($this->positionSize($candidate) < 1) {
            return RiskDecision::block(self::REASON_SIZE_ZERO);
        }

        return RiskDecision::allow();
    }

    /**
     * Quantity to trade. In percent mode the rupee risk (capital x risk%) is
     * divided by the per-share stop distance; in fixed mode a flat rupee
     * amount is divided by the entry price. Both are then clipped by the
     * max notional per position.
     */
    public function positionSize(SignalCandidate $candidate): int
    {
        $entry = $candidate->entryPrice;

        if ($entry <= 0) {
            return 0;
        }

        $risk = config('trading.risk');

        if (($risk['sizing_mode'] ?? 'percent') === 'fixed') {
            $quantity = (int) floor($risk['fixed_amount_per_trade'] / $entry);
        } else {
            $riskPerShare = $candidate->riskPerShare();

            if ($riskPerShare <= 0) {
                return 0;
            }

            $rupeeRisk = $risk['capital'] * ($risk['risk_percent_per_trade'] / 100);
            $quantity = (int) floor($rupeeRisk / $riskPerShare);
        }

        $maxByNotional = (int) floor($risk['max_position_value'] / $entry);

        return max(0, min($quantity, $maxByNotional));
    }

    public function openPositionCount(): int
    {
        return Trade::open()->count();
    }

    public function hasOpenPosition(string $symbol): bool
    {
        return Trade::open()->where('symbol', $symbol)->exists();
    }

    /** Realised P&L from trades closed today. */
    public function realisedPnlToday(): float
    {
        return (float) Trade::query()
            ->where('status', Trade::STATUS_CLOSED)
            ->whereDate('closed_at', $this->clock->now()->toDateString())
            ->sum('pnl');
    }

    /**
     * Realised P&L plus whatever is currently marked to market on open
     * positions. Pass last prices keyed by symbol to include unrealised.
     *
     * @param  array<string, float>  $lastPrices
     */
    public function dailyPnl(array $lastPrices = []): float
    {
        $unrealised = Trade::open()->get()->sum(
            fn (Trade $trade) => isset($lastPrices[$trade->symbol])
                ? $trade->unrealisedPnl($lastPrices[$trade->symbol])
                : 0.0
        );

        return round($this->realisedPnlToday() + $unrealised, 2);
    }

    /** @param array<string, float> $lastPrices */
    public function dailyLossBreached(array $lastPrices = []): bool
    {
        $limit = (float) config('trading.risk.max_daily_loss');

        if ($limit <= 0) {
            return false;
        }

        return $this->dailyPnl($lastPrices) <= -abs($limit);
    }

    /**
     * The kill switch. A halt tripped by the daily loss limit lifts by itself
     * on the next trading day; a manual halt has to be cleared manually.
     */
    public function autoTradingEnabled(): bool
    {
        $state = TradingState::current();

        if ($state->auto_trading_enabled) {
            return true;
        }

        $autoResumable = $state->disabled_reason === self::REASON_DAILY_LOSS
            && $state->halted_for_date !== null
            && $state->halted_for_date->lt($this->clock->now()->startOfDay());

        if ($autoResumable) {
            $this->enableAutoTrading();

            return true;
        }

        return false;
    }

    public function disableAutoTrading(string $reason): TradingState
    {
        $state = TradingState::current();

        $state->update([
            'auto_trading_enabled' => false,
            'disabled_reason' => $reason,
            'disabled_at' => now(),
            'halted_for_date' => $this->clock->now()->toDateString(),
        ]);

        return $state;
    }

    public function enableAutoTrading(): TradingState
    {
        $state = TradingState::current();

        $state->update([
            'auto_trading_enabled' => true,
            'disabled_reason' => null,
            'disabled_at' => null,
            'halted_for_date' => null,
        ]);

        return $state;
    }
}
