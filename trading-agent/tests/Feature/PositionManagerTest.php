<?php

namespace Tests\Feature;

use App\Models\Trade;
use App\Models\TradingState;
use App\Services\Trading\PositionManager;
use App\Services\Upstox\UpstoxAuthService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PositionManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 12:00:00', 'Asia/Kolkata'));
        config()->set('trading.paper_trading', true);
        app(UpstoxAuthService::class)->store('test-token');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function trade(array $attributes = []): Trade
    {
        return Trade::create(array_merge([
            'symbol' => 'RELIANCE',
            'instrument_key' => 'NSE_EQ|INE002A01018',
            'side' => 'BUY',
            'quantity' => 10,
            'entry_price' => 100,
            'stop_loss' => 98,
            'target' => 104,
            'status' => Trade::STATUS_OPEN,
            'is_paper' => true,
        ], $attributes));
    }

    private function fakeQuote(float $price): void
    {
        Http::fake(['*/market-quote/ltp*' => Http::response(['status' => 'success', 'data' => [
            'NSE_EQ:RELIANCE' => ['instrument_key' => 'NSE_EQ|INE002A01018', 'last_price' => $price],
        ]])]);
    }

    public function test_a_long_position_is_closed_when_the_target_is_hit(): void
    {
        $trade = $this->trade();
        $this->fakeQuote(105.0);

        $result = app(PositionManager::class)->syncOpenPositions();

        $this->assertSame(1, $result['closed']);

        $trade->refresh();
        $this->assertSame(Trade::STATUS_CLOSED, $trade->status);
        $this->assertSame('target_hit', $trade->exit_reason);
        $this->assertSame(50.0, $trade->pnl);            // 10 shares x ₹5
    }

    public function test_a_long_position_is_closed_when_the_stop_is_hit(): void
    {
        $trade = $this->trade();
        $this->fakeQuote(97.5);

        app(PositionManager::class)->syncOpenPositions();

        $trade->refresh();
        $this->assertSame('stop_hit', $trade->exit_reason);
        $this->assertSame(-25.0, $trade->pnl);
    }

    public function test_a_position_between_stop_and_target_is_left_alone(): void
    {
        $trade = $this->trade();
        $this->fakeQuote(101.0);

        $result = app(PositionManager::class)->syncOpenPositions();

        $this->assertSame(0, $result['closed']);
        $this->assertSame(Trade::STATUS_OPEN, $trade->fresh()->status);
        $this->assertSame(10.0, $result['pnl']);
    }

    public function test_short_exits_use_the_mirrored_thresholds(): void
    {
        $trade = $this->trade(['side' => 'SELL', 'stop_loss' => 102, 'target' => 96]);
        $this->fakeQuote(95.5);

        app(PositionManager::class)->syncOpenPositions();

        $trade->refresh();
        $this->assertSame('target_hit', $trade->exit_reason);
        $this->assertSame(45.0, $trade->pnl);            // short from 100, out at 95.5
    }

    public function test_breaching_the_daily_loss_limit_during_a_sync_halts_trading(): void
    {
        config()->set('trading.risk.max_daily_loss', 100);

        $this->trade(['quantity' => 100]);
        $this->fakeQuote(97.5);                          // -₹250 realised on the stop

        app(PositionManager::class)->syncOpenPositions();

        $this->assertFalse(TradingState::current()->auto_trading_enabled);
    }

    public function test_close_all_squares_off_everything_for_the_eod_job(): void
    {
        $this->trade();
        $this->trade(['symbol' => 'TCS']);
        $this->fakeQuote(101.0);

        $closed = app(PositionManager::class)->closeAll();

        // Only RELIANCE has a quote; TCS falls back to its entry price.
        $this->assertSame(2, $closed);
        $this->assertSame(0, Trade::open()->count());
        $this->assertSame('eod_squareoff', Trade::where('symbol', 'TCS')->sole()->exit_reason);
    }

    public function test_a_quote_failure_leaves_positions_untouched(): void
    {
        $trade = $this->trade();
        Http::fake(['*/market-quote/ltp*' => Http::response(['status' => 'error'], 500)]);

        $result = app(PositionManager::class)->syncOpenPositions();

        $this->assertSame(0, $result['closed']);
        $this->assertSame(Trade::STATUS_OPEN, $trade->fresh()->status);
    }
}
