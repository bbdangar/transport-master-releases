<?php

namespace App\Console\Commands;

use App\Models\WatchlistItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class ResolveWatchlistInstruments extends Command
{
    protected $signature = 'watchlist:resolve-instruments
                            {--url=https://assets.upstox.com/market-quote/instruments/exchange/NSE.json.gz : Instrument master URL}
                            {--force : Re-resolve symbols that already have an instrument key}';

    protected $description = 'Fill in Upstox instrument keys for watchlist symbols from the instrument master';

    public function handle(): int
    {
        $this->info('Downloading Upstox instrument master...');

        $response = Http::timeout(120)->get($this->option('url'));

        if ($response->failed()) {
            $this->error('Download failed: HTTP '.$response->status());

            return self::FAILURE;
        }

        $body = $response->body();

        // The master is served gzipped; some proxies decompress it in transit.
        if (str_starts_with($body, "\x1f\x8b")) {
            $body = gzdecode($body);
        }

        $instruments = json_decode((string) $body, true);

        if (! is_array($instruments)) {
            $this->error('Could not parse the instrument master.');

            return self::FAILURE;
        }

        $index = [];

        foreach ($instruments as $instrument) {
            $segment = $instrument['segment'] ?? null;
            $type = $instrument['instrument_type'] ?? null;
            $symbol = $instrument['trading_symbol'] ?? $instrument['tradingsymbol'] ?? null;

            if ($segment !== 'NSE_EQ' || $type !== 'EQ' || $symbol === null) {
                continue;
            }

            $index[strtoupper($symbol)] = $instrument['instrument_key'] ?? null;
        }

        $this->info('Indexed '.count($index).' NSE equity instruments.');

        $query = WatchlistItem::query();

        if (! $this->option('force')) {
            $query->whereNull('instrument_key');
        }

        $resolved = 0;
        $unmatched = [];

        foreach ($query->get() as $item) {
            $key = $index[strtoupper($item->symbol)] ?? null;

            if ($key === null) {
                $unmatched[] = $item->symbol;

                continue;
            }

            $item->update(['instrument_key' => $key]);
            $resolved++;
        }

        $this->info("Resolved {$resolved} instrument keys.");

        if ($unmatched !== []) {
            // Usually a renamed ticker or an index constituent that has changed.
            $this->warn('Unmatched symbols ('.count($unmatched).'): '.implode(', ', $unmatched));
        }

        return self::SUCCESS;
    }
}
