<?php

namespace Database\Seeders;

use App\Models\WatchlistItem;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeds the Nifty 100 constituents from database/data/nifty100.csv.
 *
 * The CSV carries symbols only — instrument keys are broker-specific and are
 * filled in by `php artisan watchlist:resolve-instruments`, which reads the
 * Upstox instrument master. Index composition changes periodically, so refresh
 * the CSV from the NSE index factsheet every so often.
 */
class WatchlistSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('data/nifty100.csv');

        if (! is_readable($path)) {
            throw new RuntimeException("Watchlist CSV not found at {$path}");
        }

        $handle = fopen($path, 'rb');
        fgetcsv($handle);   // header

        $seen = [];

        while (($row = fgetcsv($handle)) !== false) {
            if ($row === [null] || ! isset($row[0]) || trim($row[0]) === '') {
                continue;
            }

            $symbol = strtoupper(trim($row[0]));
            $seen[] = $symbol;

            WatchlistItem::updateOrCreate(
                ['symbol' => $symbol],
                ['name' => trim($row[1] ?? ''), 'exchange' => 'NSE_EQ', 'is_active' => true],
            );
        }

        fclose($handle);

        // Anything no longer in the index stays in the table but is parked, so
        // historical signals and trades keep resolving.
        WatchlistItem::whereNotIn('symbol', $seen)->update(['is_active' => false]);

        $this->command?->info('Seeded '.count($seen).' watchlist symbols.');
    }
}
