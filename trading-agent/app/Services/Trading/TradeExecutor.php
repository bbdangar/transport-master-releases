<?php

namespace App\Services\Trading;

use App\Exceptions\BrokerException;
use App\Models\Signal;
use App\Models\Trade;
use App\Models\WatchlistItem;
use App\Services\Risk\RiskManager;
use App\Services\Upstox\OrderService;
use Illuminate\Support\Facades\Log;

/**
 * Turns an approved Signal into a Trade. Risk rails are applied here, so this
 * is the only place that creates entry orders.
 */
class TradeExecutor
{
    public function __construct(
        private readonly RiskManager $risk,
        private readonly OrderService $orders,
    ) {}

    /** Returns the created Trade, or null when a risk rail skipped the signal. */
    public function execute(Signal $signal): ?Trade
    {
        if ($signal->status === Signal::STATUS_EXECUTED) {
            return $signal->trades()->latest('id')->first();
        }

        $candidate = $signal->toCandidate();
        $decision = $this->risk->check($candidate);

        if ($decision->blocked()) {
            $signal->markSkipped($decision->reason);

            return null;
        }

        $item = WatchlistItem::where('symbol', $signal->symbol)->first();

        if ($item === null || blank($item->instrument_key)) {
            $signal->markSkipped('missing_instrument_key');

            return null;
        }

        $quantity = $this->risk->positionSize($candidate);
        $side = $signal->isLong() ? 'BUY' : 'SELL';

        $trade = Trade::create([
            'signal_id' => $signal->id,
            'symbol' => $signal->symbol,
            'instrument_key' => $item->instrument_key,
            'side' => $side,
            'quantity' => $quantity,
            'stop_loss' => $signal->stop_loss,
            'target' => $signal->target,
            'status' => Trade::STATUS_PENDING,
            'is_paper' => $this->orders->isPaperMode(),
        ]);

        $request = new OrderRequest(
            symbol: $signal->symbol,
            instrumentKey: $item->instrument_key,
            side: $side,
            quantity: $quantity,
            price: $signal->entry_price,
            tag: 'sig-'.$signal->id,
        );

        try {
            $result = $this->orders->place($request, $trade);
        } catch (BrokerException $e) {
            $trade->update(['status' => Trade::STATUS_REJECTED, 'exit_reason' => 'order_rejected']);
            $signal->update(['status' => Signal::STATUS_FAILED, 'skip_reason' => 'order_rejected']);

            Log::error('Entry order rejected', [
                'signal_id' => $signal->id,
                'symbol' => $signal->symbol,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        $trade->update([
            'broker_order_id' => $result['order_id'],
            // Market orders fill near the signal price; the EOD reconcile job
            // corrects this from the broker's fill data on live runs.
            'entry_price' => $signal->entry_price,
            'status' => Trade::STATUS_OPEN,
            'placed_at' => now(),
        ]);

        $signal->update(['status' => Signal::STATUS_EXECUTED]);

        return $trade->refresh();
    }
}
