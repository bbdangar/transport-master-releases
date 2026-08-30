<?php

namespace App\Services\Strategy;

use App\Jobs\ExecuteTradeSignal;
use App\Models\Signal;
use App\Models\WatchlistItem;
use App\Services\Upstox\MarketDataService;
use Illuminate\Support\Facades\Log;

/**
 * Runs the strategy across the watchlist and records every hit.
 *
 * Signals are persisted whether or not they are traded — the skipped ones are
 * what make a later backtest honest — and execution is handed to a queued job
 * so a slow broker call never stalls the scan.
 */
class StrategyScanner
{
    public function __construct(
        private readonly MarketDataService $marketData,
        private readonly BreakoutStrategy $strategy,
    ) {}

    /**
     * @return array{scanned: int, signals: int, dispatched: int}
     */
    public function scan(bool $dispatch = true): array
    {
        $items = WatchlistItem::active()->orderBy('symbol')->get();
        $signals = 0;
        $dispatched = 0;

        foreach ($items as $item) {
            $candidate = $this->evaluateSymbol($item);

            if ($candidate === null) {
                continue;
            }

            $signal = $this->record($candidate);

            // record() returns null when this candle already produced a signal.
            if ($signal === null) {
                continue;
            }

            $signals++;

            if ($dispatch) {
                $signal->update(['status' => Signal::STATUS_QUEUED]);
                ExecuteTradeSignal::dispatch($signal->id);
                $dispatched++;
            }
        }

        return ['scanned' => $items->count(), 'signals' => $signals, 'dispatched' => $dispatched];
    }

    public function evaluateSymbol(WatchlistItem $item): ?SignalCandidate
    {
        $lookback = (int) config('trading.strategy.consolidation_lookback');
        $rsiPeriod = (int) config('trading.strategy.rsi_period');

        $candles = $this->marketData->series(
            $item->symbol,
            limit: max($lookback, $rsiPeriod) * 3 + 10,
        );

        if ($candles->isEmpty()) {
            return null;
        }

        return $this->strategy->evaluate($item->symbol, $candles);
    }

    /** Persist a candidate, or return null if this candle is already logged. */
    public function record(SignalCandidate $candidate): ?Signal
    {
        $exists = Signal::query()
            ->where('symbol', $candidate->symbol)
            ->where('direction', $candidate->direction)
            ->where('generated_at', $candidate->generatedAt)
            ->exists();

        if ($exists) {
            return null;
        }

        $signal = Signal::create($candidate->toArray() + ['status' => Signal::STATUS_GENERATED]);

        Log::info('Signal generated', [
            'symbol' => $candidate->symbol,
            'direction' => $candidate->direction,
            'entry' => $candidate->entryPrice,
            'confidence' => $candidate->confidence,
        ]);

        return $signal;
    }
}
