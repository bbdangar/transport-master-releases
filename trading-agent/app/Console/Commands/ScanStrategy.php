<?php

namespace App\Console\Commands;

use App\Models\WatchlistItem;
use App\Services\Strategy\StrategyScanner;
use App\Support\MarketClock;
use Illuminate\Console\Command;

class ScanStrategy extends Command
{
    protected $signature = 'strategy:scan
                            {--dry : Evaluate and report without recording or dispatching anything}
                            {--no-dispatch : Record signals but do not queue them for execution}
                            {--force : Run even when the market is closed}';

    protected $description = 'Run the breakout strategy across the watchlist and queue any signals';

    public function handle(StrategyScanner $scanner, MarketClock $clock): int
    {
        if (! $this->option('force') && ! $this->option('dry') && ! $clock->isOpen()) {
            $this->line('Market is closed — skipping scan. Use --force to override.');

            return self::SUCCESS;
        }

        if ($this->option('dry')) {
            return $this->dryRun($scanner);
        }

        $result = $scanner->scan(dispatch: ! $this->option('no-dispatch'));

        $this->info(sprintf(
            'Scanned %d symbols — %d new signals, %d queued for execution.',
            $result['scanned'],
            $result['signals'],
            $result['dispatched'],
        ));

        return self::SUCCESS;
    }

    private function dryRun(StrategyScanner $scanner): int
    {
        $rows = [];

        foreach (WatchlistItem::active()->orderBy('symbol')->get() as $item) {
            $candidate = $scanner->evaluateSymbol($item);

            if ($candidate !== null) {
                $rows[] = [
                    $candidate->symbol,
                    $candidate->direction,
                    $candidate->entryPrice,
                    $candidate->stopLoss,
                    $candidate->target,
                    $candidate->rsi,
                    $candidate->volumeRatio,
                    $candidate->confidence,
                ];
            }
        }

        if ($rows === []) {
            $this->line('No signals.');

            return self::SUCCESS;
        }

        $this->table(
            ['Symbol', 'Dir', 'Entry', 'Stop', 'Target', 'RSI', 'Vol x', 'Conf'],
            $rows,
        );

        return self::SUCCESS;
    }
}
