<?php

namespace App\Console\Commands;

use App\Models\Signal;
use App\Models\Trade;
use App\Services\Risk\RiskManager;
use App\Services\Trading\PositionManager;
use App\Support\MarketClock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class EndOfDay extends Command
{
    protected $signature = 'trading:eod {--keep-open : Skip the square-off and only log the summary}';

    protected $description = 'Square off intraday positions and log the daily summary';

    public function handle(PositionManager $positions, RiskManager $risk, MarketClock $clock): int
    {
        $closed = 0;

        if (! $this->option('keep-open')) {
            $closed = $positions->closeAll();
            $this->info("Squared off {$closed} open positions.");
        }

        $today = $clock->now()->toDateString();

        $trades = Trade::whereDate('created_at', $today)->get();
        $signals = Signal::whereDate('generated_at', $today)->get();

        $summary = [
            'date' => $today,
            'signals_generated' => $signals->count(),
            'signals_executed' => $signals->where('status', Signal::STATUS_EXECUTED)->count(),
            'signals_skipped' => $signals->where('status', Signal::STATUS_SKIPPED)->count(),
            'trades_placed' => $trades->count(),
            'positions_closed' => $closed,
            'realised_pnl' => $risk->realisedPnlToday(),
            'auto_trading_enabled' => $risk->autoTradingEnabled(),
        ];

        Log::info('EOD summary', $summary);

        $this->table(['Metric', 'Value'], collect($summary)->map(
            fn ($value, $key) => [$key, is_bool($value) ? ($value ? 'yes' : 'no') : $value]
        )->values()->all());

        return self::SUCCESS;
    }
}
