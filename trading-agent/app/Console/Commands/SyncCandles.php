<?php

namespace App\Console\Commands;

use App\Exceptions\BrokerException;
use App\Models\WatchlistItem;
use App\Services\Upstox\MarketDataService;
use App\Support\MarketClock;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SyncCandles extends Command
{
    protected $signature = 'market:sync-candles
                            {--symbol=* : Limit the sync to specific symbols}
                            {--interval= : Candle interval (defaults to the configured one)}
                            {--days= : Backfill this many calendar days of history instead of today}
                            {--force : Run even when the market is closed}';

    protected $description = 'Fetch OHLCV candles for the watchlist from the broker';

    public function handle(MarketDataService $marketData, MarketClock $clock): int
    {
        if (! $this->option('force') && ! $this->option('days') && ! $clock->isOpen()) {
            $this->line('Market is closed — nothing to sync. Use --force to override.');

            return self::SUCCESS;
        }

        $items = WatchlistItem::active()->whereNotNull('instrument_key');

        if ($symbols = $this->option('symbol')) {
            $items->whereIn('symbol', array_map('strtoupper', $symbols));
        }

        $items = $items->orderBy('symbol')->get();

        if ($items->isEmpty()) {
            $this->warn('No watchlist symbols with instrument keys. Run watchlist:resolve-instruments first.');

            return self::FAILURE;
        }

        $interval = $this->option('interval');
        $days = $this->option('days') ? (int) $this->option('days') : null;
        $written = 0;
        $failed = [];

        $bar = $this->output->createProgressBar($items->count());
        $bar->start();

        foreach ($items as $item) {
            try {
                $written += $days === null
                    ? $marketData->syncIntradayCandles($item, $interval)
                    : $marketData->syncHistoricalCandles(
                        $item,
                        CarbonImmutable::now($clock->timezone())->subDays($days),
                        CarbonImmutable::now($clock->timezone()),
                        $interval,
                    );
            } catch (BrokerException $e) {
                // One bad symbol should not abort the whole sync.
                $failed[$item->symbol] = $e->getMessage();
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Wrote {$written} candles across {$items->count()} symbols.");

        if ($failed !== []) {
            $this->warn(count($failed).' symbols failed:');

            foreach ($failed as $symbol => $message) {
                $this->line("  {$symbol}: {$message}");
            }
        }

        return self::SUCCESS;
    }
}
