<?php

namespace App\Jobs;

use App\Exceptions\BrokerException;
use App\Models\Signal;
use App\Services\Trading\TradeExecutor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Places the entry order for a signal off the scanning path, so a slow or
 * failing broker call cannot hold up the rest of the scan.
 */
class ExecuteTradeSignal implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [5, 15];

    public function __construct(public readonly int $signalId) {}

    public function handle(TradeExecutor $executor): void
    {
        $signal = Signal::find($this->signalId);

        if ($signal === null) {
            return;
        }

        // Anything already resolved (executed, skipped, failed) is not retried.
        if (! in_array($signal->status, [Signal::STATUS_GENERATED, Signal::STATUS_QUEUED], true)) {
            return;
        }

        try {
            $trade = $executor->execute($signal);
        } catch (BrokerException $e) {
            // The executor has already marked the signal failed and audited
            // the attempt; rethrow so the queue records the failure too.
            throw $e;
        }

        if ($trade === null) {
            Log::info('Signal skipped by risk rules', [
                'signal_id' => $signal->id,
                'symbol' => $signal->symbol,
                'reason' => $signal->fresh()->skip_reason,
            ]);
        }
    }

    public function failed(\Throwable $e): void
    {
        Signal::where('id', $this->signalId)
            ->whereIn('status', [Signal::STATUS_GENERATED, Signal::STATUS_QUEUED])
            ->update(['status' => Signal::STATUS_FAILED, 'skip_reason' => 'execution_failed']);
    }
}
