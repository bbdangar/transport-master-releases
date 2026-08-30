<?php

namespace Tests\Feature;

use App\Models\Candle;
use App\Models\WatchlistItem;
use App\Services\Upstox\MarketDataService;
use App\Services\Upstox\UpstoxAuthService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketDataServiceTest extends TestCase
{
    use RefreshDatabase;

    private WatchlistItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        app(UpstoxAuthService::class)->store('test-token');

        $this->item = WatchlistItem::create([
            'symbol' => 'RELIANCE',
            'instrument_key' => 'NSE_EQ|INE002A01018',
        ]);
    }

    public function test_it_stores_intraday_candles_oldest_first(): void
    {
        // Upstox returns newest-first.
        Http::fake(['*/historical-candle/intraday/*' => Http::response(['status' => 'success', 'data' => ['candles' => [
            ['2026-02-02T09:30:00+05:30', 101, 102, 100.5, 101.5, 2000, 0],
            ['2026-02-02T09:15:00+05:30', 100, 101, 99.5, 100.8, 1500, 0],
        ]]])]);

        $written = app(MarketDataService::class)->syncIntradayCandles($this->item, '15minute');

        $this->assertSame(2, $written);
        $this->assertSame(2, Candle::count());

        $series = app(MarketDataService::class)->series('RELIANCE', '15minute');

        $this->assertSame(100.8, $series->first()->close);
        $this->assertSame(101.5, $series->last()->close);
    }

    public function test_resyncing_updates_the_in_progress_candle_instead_of_duplicating_it(): void
    {
        Http::fake(['*/historical-candle/intraday/*' => Http::sequence()
            ->push(['status' => 'success', 'data' => ['candles' => [
                ['2026-02-02T09:15:00+05:30', 100, 101, 99.5, 100.2, 900, 0],
            ]]])
            ->push(['status' => 'success', 'data' => ['candles' => [
                ['2026-02-02T09:15:00+05:30', 100, 102, 99.5, 101.7, 2400, 0],
            ]]]),
        ]);

        $service = app(MarketDataService::class);
        $service->syncIntradayCandles($this->item, '15minute');
        $service->syncIntradayCandles($this->item, '15minute');

        $candle = Candle::sole();
        $this->assertSame(101.7, $candle->close);
        $this->assertSame(2400, $candle->volume);
    }

    public function test_historical_sync_requests_the_configured_date_range(): void
    {
        Http::fake(['*' => Http::response(['status' => 'success', 'data' => ['candles' => []]])]);

        app(MarketDataService::class)->syncHistoricalCandles(
            $this->item,
            CarbonImmutable::parse('2026-01-01'),
            CarbonImmutable::parse('2026-01-10'),
            '15minute',
        );

        Http::assertSent(fn ($request) => str_contains(
            $request->url(),
            'historical-candle/NSE_EQ%7CINE002A01018/15minute/2026-01-10/2026-01-01',
        ));
    }

    public function test_last_traded_prices_are_keyed_by_instrument_key(): void
    {
        Http::fake(['*/market-quote/ltp*' => Http::response(['status' => 'success', 'data' => [
            'NSE_EQ:RELIANCE' => ['instrument_key' => 'NSE_EQ|INE002A01018', 'last_price' => 2513.4],
        ]])]);

        $prices = app(MarketDataService::class)->lastTradedPrices(['NSE_EQ|INE002A01018']);

        $this->assertSame(['NSE_EQ|INE002A01018' => 2513.4], $prices);
    }

    public function test_no_quote_call_is_made_for_an_empty_instrument_list(): void
    {
        Http::fake();

        $this->assertSame([], app(MarketDataService::class)->lastTradedPrices([]));

        Http::assertNothingSent();
    }

    public function test_malformed_candle_rows_are_skipped(): void
    {
        Http::fake(['*/historical-candle/intraday/*' => Http::response(['status' => 'success', 'data' => ['candles' => [
            ['2026-02-02T09:15:00+05:30', 100, 101],
            ['2026-02-02T09:30:00+05:30', 101, 102, 100.5, 101.5, 2000, 0],
        ]]])]);

        $this->assertSame(1, app(MarketDataService::class)->syncIntradayCandles($this->item, '15minute'));
    }
}
