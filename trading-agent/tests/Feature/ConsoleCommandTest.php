<?php

namespace Tests\Feature;

use App\Models\BrokerToken;
use App\Models\Candle;
use App\Models\Trade;
use App\Models\TradingState;
use App\Models\WatchlistItem;
use App\Services\Upstox\UpstoxAuthService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConsoleCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 12:00:00', 'Asia/Kolkata'));
        config()->set('trading.paper_trading', true);
        config()->set('trading.upstox.client_id', 'cid');
        config()->set('trading.upstox.client_secret', 'secret');
        config()->set('trading.upstox.redirect_uri', 'http://localhost/broker/upstox/callback');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_the_kill_switch_command_halts_and_resumes(): void
    {
        $this->artisan('trading:kill')->assertSuccessful();
        $this->assertFalse(TradingState::current()->auto_trading_enabled);

        $this->artisan('trading:kill --resume')->assertSuccessful();
        $this->assertTrue(TradingState::current()->fresh()->auto_trading_enabled);
    }

    public function test_the_status_command_reports_paper_mode(): void
    {
        $this->artisan('trading:status')
            ->expectsOutputToContain('PAPER')
            ->assertSuccessful();
    }

    public function test_refresh_token_exchanges_an_authorization_code(): void
    {
        Http::fake(['*/login/authorization/token' => Http::response(['access_token' => 'tok', 'user_id' => 'UP1'])]);

        $this->artisan('broker:refresh-token --code=abc')->assertSuccessful();

        $this->assertSame('UP1', BrokerToken::sole()->user_identifier);
        $this->assertTrue(app(UpstoxAuthService::class)->hasValidToken());
    }

    public function test_refresh_token_can_print_the_authorization_url(): void
    {
        $this->artisan('broker:refresh-token --url')
            ->expectsOutputToContain('login/authorization/dialog')
            ->assertSuccessful();
    }

    public function test_refresh_token_reports_a_rejected_code(): void
    {
        Http::fake(['*/login/authorization/token' => Http::response(['errors' => [['message' => 'bad code']]], 400)]);

        $this->artisan('broker:refresh-token --code=abc')->assertFailed();
        $this->assertSame(0, BrokerToken::count());
    }

    public function test_sync_candles_does_nothing_when_the_market_is_closed(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 20:00:00', 'Asia/Kolkata'));
        Http::fake();

        $this->artisan('market:sync-candles')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_sync_candles_fetches_for_resolved_symbols(): void
    {
        app(UpstoxAuthService::class)->store('tok');
        WatchlistItem::create(['symbol' => 'RELIANCE', 'instrument_key' => 'NSE_EQ|INE002A01018']);

        Http::fake(['*/historical-candle/intraday/*' => Http::response(['status' => 'success', 'data' => ['candles' => [
            ['2026-02-02T09:15:00+05:30', 100, 101, 99.5, 100.8, 1500, 0],
        ]]])]);

        $this->artisan('market:sync-candles')->assertSuccessful();

        $this->assertSame(1, Candle::count());
    }

    public function test_sync_candles_fails_when_no_instrument_keys_are_resolved(): void
    {
        WatchlistItem::create(['symbol' => 'RELIANCE']);

        $this->artisan('market:sync-candles')->assertFailed();
    }

    public function test_the_eod_command_squares_off_and_summarises(): void
    {
        app(UpstoxAuthService::class)->store('tok');

        Trade::create([
            'symbol' => 'RELIANCE',
            'instrument_key' => 'NSE_EQ|INE002A01018',
            'side' => 'BUY',
            'quantity' => 10,
            'entry_price' => 100,
            'status' => Trade::STATUS_OPEN,
            'is_paper' => true,
        ]);

        Http::fake(['*/market-quote/ltp*' => Http::response(['status' => 'success', 'data' => [
            'NSE_EQ:RELIANCE' => ['instrument_key' => 'NSE_EQ|INE002A01018', 'last_price' => 102.0],
        ]])]);

        $this->artisan('trading:eod')->assertSuccessful();

        $trade = Trade::sole();
        $this->assertSame(Trade::STATUS_CLOSED, $trade->status);
        $this->assertSame('eod_squareoff', $trade->exit_reason);
        $this->assertSame(20.0, $trade->pnl);
    }

    public function test_the_eod_command_can_leave_positions_open(): void
    {
        Trade::create([
            'symbol' => 'RELIANCE',
            'instrument_key' => 'NSE_EQ|INE002A01018',
            'side' => 'BUY',
            'quantity' => 10,
            'entry_price' => 100,
            'status' => Trade::STATUS_OPEN,
            'is_paper' => true,
        ]);

        $this->artisan('trading:eod --keep-open')->assertSuccessful();

        $this->assertSame(1, Trade::open()->count());
    }

    public function test_resolve_instruments_matches_watchlist_symbols(): void
    {
        WatchlistItem::create(['symbol' => 'RELIANCE']);
        WatchlistItem::create(['symbol' => 'DELISTED']);

        Http::fake(['*' => Http::response(json_encode([
            ['segment' => 'NSE_EQ', 'instrument_type' => 'EQ', 'trading_symbol' => 'RELIANCE', 'instrument_key' => 'NSE_EQ|INE002A01018'],
            ['segment' => 'NSE_FO', 'instrument_type' => 'FUT', 'trading_symbol' => 'RELIANCE', 'instrument_key' => 'NSE_FO|1234'],
        ]))]);

        $this->artisan('watchlist:resolve-instruments')
            ->expectsOutputToContain('DELISTED')
            ->assertSuccessful();

        $this->assertSame('NSE_EQ|INE002A01018', WatchlistItem::where('symbol', 'RELIANCE')->sole()->instrument_key);
        $this->assertNull(WatchlistItem::where('symbol', 'DELISTED')->sole()->instrument_key);
    }

    public function test_the_scan_command_skips_a_closed_market(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-01 12:00:00', 'Asia/Kolkata')); // Sunday

        $this->artisan('strategy:scan')
            ->expectsOutputToContain('Market is closed')
            ->assertSuccessful();
    }
}
