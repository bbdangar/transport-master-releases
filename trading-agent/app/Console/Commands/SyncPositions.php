<?php

namespace App\Console\Commands;

use App\Services\Trading\PositionManager;
use App\Support\MarketClock;
use Illuminate\Console\Command;

class SyncPositions extends Command
{
    protected $signature = 'trading:sync-positions {--force : Run even when the market is closed}';

    protected $description = 'Mark open positions to market and exit any that hit their stop or target';

    public function handle(PositionManager $positions, MarketClock $clock): int
    {
        if (! $this->option('force') && ! $clock->isOpen()) {
            $this->line('Market is closed — skipping position sync.');

            return self::SUCCESS;
        }

        $result = $positions->syncOpenPositions();

        $this->info(sprintf(
            'Checked %d open positions, closed %d. Day P&L: %s',
            $result['checked'],
            $result['closed'],
            number_format($result['pnl'], 2),
        ));

        return self::SUCCESS;
    }
}
