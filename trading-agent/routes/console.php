<?php

use App\Console\Commands\EndOfDay;
use App\Console\Commands\ScanStrategy;
use App\Console\Commands\SyncCandles;
use App\Console\Commands\SyncPositions;
use App\Models\Candle;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Trading schedule (all times IST)
|--------------------------------------------------------------------------
| Nothing runs outside the session: every task is fenced to weekdays and to
| the exchange window, and each command re-checks MarketClock itself so a
| stray manual run cannot trade at the wrong time.
|
| The queue worker must be running for signals to reach the broker:
|   php artisan queue:work --queue=default
*/

$timezone = config('trading.timezone');
$sessionStart = config('trading.session.open');
$sessionEnd = config('trading.session.close');

// Candle sync, then a scan right after so the strategy always sees fresh data.
Schedule::command(SyncCandles::class)
    ->everyFiveMinutes()
    ->weekdays()
    ->timezone($timezone)
    ->between($sessionStart, $sessionEnd)
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command(ScanStrategy::class)
    ->everyFiveMinutes()
    ->weekdays()
    ->timezone($timezone)
    ->between($sessionStart, $sessionEnd)
    ->withoutOverlapping()
    ->runInBackground();

// Stops and targets are checked more often than the candle cadence.
Schedule::command(SyncPositions::class)
    ->everyMinute()
    ->weekdays()
    ->timezone($timezone)
    ->between($sessionStart, $sessionEnd)
    ->withoutOverlapping();

// Square off and log the day, just after the close.
Schedule::command(EndOfDay::class)
    ->weekdays()
    ->timezone($timezone)
    ->dailyAt('15:25')
    ->withoutOverlapping();

// Keep the candle table from growing without bound.
Schedule::call(function (): void {
    Candle::where('opened_at', '<', now()->subDays(90))->delete();
})->weekly()->name('prune-candles')->onOneServer();
