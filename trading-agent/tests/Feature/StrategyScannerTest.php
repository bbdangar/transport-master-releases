<?php

namespace Tests\Feature;

use App\Jobs\ExecuteTradeSignal;
use App\Models\Candle;
use App\Models\Signal;
use App\Models\WatchlistItem;
use App\Services\Strategy\StrategyScanner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StrategyScannerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 12:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /** A tight base plus a high-volume breakout, written straight to candles. */
    private function seedBreakout(string $symbol): void
    {
        WatchlistItem::create(['symbol' => $symbol, 'instrument_key' => 'NSE_EQ|'.$symbol]);

        $start = CarbonImmutable::parse('2026-02-02 03:45:00');   // UTC

        for ($i = 0; $i < 20; $i++) {
            Candle::create([
                'symbol' => $symbol,
                'interval' => '15minute',
                'opened_at' => $start->addMinutes(15 * $i),
                'open' => 100, 'high' => 100.5, 'low' => 100,
                'close' => $i % 2 === 0 ? 100 : 100.5,
                'volume' => 1000,
            ]);
        }

        Candle::create([
            'symbol' => $symbol,
            'interval' => '15minute',
            'opened_at' => $start->addMinutes(300),
            'open' => 100.5, 'high' => 103.2, 'low' => 100.4, 'close' => 103,
            'volume' => 3000,
        ]);
    }

    private function seedFlat(string $symbol): void
    {
        WatchlistItem::create(['symbol' => $symbol, 'instrument_key' => 'NSE_EQ|'.$symbol]);

        $start = CarbonImmutable::parse('2026-02-02 03:45:00');

        for ($i = 0; $i < 21; $i++) {
            Candle::create([
                'symbol' => $symbol,
                'interval' => '15minute',
                'opened_at' => $start->addMinutes(15 * $i),
                'open' => 100, 'high' => 100.5, 'low' => 100,
                'close' => $i % 2 === 0 ? 100 : 100.5,
                'volume' => 1000,
            ]);
        }
    }

    public function test_it_records_a_signal_and_queues_it_for_execution(): void
    {
        Queue::fake();
        $this->seedBreakout('RELIANCE');
        $this->seedFlat('TCS');

        $result = app(StrategyScanner::class)->scan();

        $this->assertSame(2, $result['scanned']);
        $this->assertSame(1, $result['signals']);
        $this->assertSame(1, $result['dispatched']);

        $signal = Signal::sole();
        $this->assertSame('RELIANCE', $signal->symbol);
        $this->assertSame(Signal::STATUS_QUEUED, $signal->status);

        Queue::assertPushed(ExecuteTradeSignal::class, fn ($job) => $job->signalId === $signal->id);
    }

    public function test_rescanning_the_same_candle_does_not_duplicate_the_signal(): void
    {
        Queue::fake();
        $this->seedBreakout('RELIANCE');

        app(StrategyScanner::class)->scan();
        $second = app(StrategyScanner::class)->scan();

        $this->assertSame(0, $second['signals']);
        $this->assertSame(1, Signal::count());
        Queue::assertPushed(ExecuteTradeSignal::class, 1);
    }

    public function test_no_dispatch_records_the_signal_without_queueing_it(): void
    {
        Queue::fake();
        $this->seedBreakout('RELIANCE');

        $result = app(StrategyScanner::class)->scan(dispatch: false);

        $this->assertSame(1, $result['signals']);
        $this->assertSame(0, $result['dispatched']);
        $this->assertSame(Signal::STATUS_GENERATED, Signal::sole()->status);
        Queue::assertNothingPushed();
    }

    public function test_symbols_without_candles_are_skipped_quietly(): void
    {
        WatchlistItem::create(['symbol' => 'INFY', 'instrument_key' => 'NSE_EQ|INFY']);

        $result = app(StrategyScanner::class)->scan();

        $this->assertSame(1, $result['scanned']);
        $this->assertSame(0, $result['signals']);
    }

    public function test_inactive_watchlist_symbols_are_not_scanned(): void
    {
        $this->seedBreakout('RELIANCE');
        WatchlistItem::where('symbol', 'RELIANCE')->update(['is_active' => false]);

        $result = app(StrategyScanner::class)->scan();

        $this->assertSame(0, $result['scanned']);
        $this->assertSame(0, Signal::count());
    }
}
