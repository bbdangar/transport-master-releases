<?php

namespace Tests\Feature;

use App\Exceptions\BrokerException;
use App\Jobs\ExecuteTradeSignal;
use App\Models\Signal;
use App\Models\Trade;
use App\Models\WatchlistItem;
use App\Services\Risk\RiskManager;
use App\Services\Trading\TradeExecutor;
use App\Services\Upstox\UpstoxAuthService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TradeExecutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 11:00:00', 'Asia/Kolkata'));
        config()->set('trading.paper_trading', true);
        config()->set('trading.risk.max_concurrent_positions', 5);
        config()->set('trading.risk.sizing_mode', 'fixed');
        config()->set('trading.risk.fixed_amount_per_trade', 10000);
        config()->set('trading.risk.max_position_value', 25000);

        WatchlistItem::create([
            'symbol' => 'RELIANCE',
            'name' => 'Reliance Industries',
            'instrument_key' => 'NSE_EQ|INE002A01018',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function signal(array $attributes = []): Signal
    {
        return Signal::create(array_merge([
            'symbol' => 'RELIANCE',
            'direction' => 'long',
            'entry_price' => 100,
            'stop_loss' => 98,
            'target' => 104,
            'confidence' => 0.9,
            'rsi' => 62,
            'volume_ratio' => 2.1,
            'range_high' => 99.5,
            'range_low' => 98.5,
            'status' => Signal::STATUS_GENERATED,
            'generated_at' => now(),
        ], $attributes));
    }

    public function test_it_opens_a_paper_position_from_a_signal(): void
    {
        Http::fake();

        $trade = app(TradeExecutor::class)->execute($this->signal());

        Http::assertNothingSent();

        $this->assertNotNull($trade);
        $this->assertSame('RELIANCE', $trade->symbol);
        $this->assertSame('BUY', $trade->side);
        $this->assertSame(100, $trade->quantity);          // ₹10,000 / ₹100
        $this->assertSame(Trade::STATUS_OPEN, $trade->status);
        $this->assertTrue($trade->is_paper);
        $this->assertStringStartsWith('paper-', $trade->broker_order_id);
        $this->assertSame(Signal::STATUS_EXECUTED, $trade->signal->status);
    }

    public function test_a_short_signal_places_a_sell_order(): void
    {
        config()->set('trading.strategy.allow_shorts', true);

        $trade = app(TradeExecutor::class)->execute($this->signal([
            'direction' => 'short',
            'stop_loss' => 102,
            'target' => 96,
        ]));

        $this->assertSame('SELL', $trade->side);
    }

    public function test_a_blocked_signal_is_recorded_as_skipped_and_places_nothing(): void
    {
        app(RiskManager::class)->disableAutoTrading('manual_kill_switch');

        $signal = $this->signal();
        $trade = app(TradeExecutor::class)->execute($signal);

        $this->assertNull($trade);
        $this->assertSame(Signal::STATUS_SKIPPED, $signal->fresh()->status);
        $this->assertSame(RiskManager::REASON_KILL_SWITCH, $signal->fresh()->skip_reason);
        $this->assertSame(0, Trade::count());
    }

    public function test_a_symbol_without_an_instrument_key_is_skipped(): void
    {
        WatchlistItem::where('symbol', 'RELIANCE')->update(['instrument_key' => null]);

        $signal = $this->signal();

        $this->assertNull(app(TradeExecutor::class)->execute($signal));
        $this->assertSame('missing_instrument_key', $signal->fresh()->skip_reason);
    }

    public function test_executing_an_already_executed_signal_does_not_double_up(): void
    {
        $executor = app(TradeExecutor::class);
        $signal = $this->signal();

        $executor->execute($signal);
        $executor->execute($signal->fresh());

        $this->assertSame(1, Trade::count());
    }

    public function test_the_scanner_queues_execution_rather_than_placing_inline(): void
    {
        Queue::fake();

        $signal = $this->signal();
        ExecuteTradeSignal::dispatch($signal->id);

        Queue::assertPushed(ExecuteTradeSignal::class, fn ($job) => $job->signalId === $signal->id);
    }

    public function test_the_job_places_the_order_when_it_runs(): void
    {
        $signal = $this->signal(['status' => Signal::STATUS_QUEUED]);

        (new ExecuteTradeSignal($signal->id))->handle(app(TradeExecutor::class));

        $this->assertSame(Signal::STATUS_EXECUTED, $signal->fresh()->status);
        $this->assertSame(1, Trade::count());
    }

    public function test_the_job_ignores_a_signal_that_was_already_resolved(): void
    {
        $signal = $this->signal(['status' => Signal::STATUS_SKIPPED, 'skip_reason' => 'manual']);

        (new ExecuteTradeSignal($signal->id))->handle(app(TradeExecutor::class));

        $this->assertSame(0, Trade::count());
    }

    public function test_a_live_broker_rejection_marks_the_trade_rejected(): void
    {
        config()->set('trading.paper_trading', false);
        app(UpstoxAuthService::class)->store('test-token');

        Http::fake([
            '*/order/place' => Http::response([
                'status' => 'error',
                'errors' => [['message' => 'Margin shortfall']],
            ], 400),
        ]);

        $signal = $this->signal();

        try {
            app(TradeExecutor::class)->execute($signal);
            $this->fail('Expected the broker rejection to surface.');
        } catch (BrokerException $e) {
            $this->assertStringContainsString('Margin shortfall', $e->getMessage());
        }

        $this->assertSame(Trade::STATUS_REJECTED, Trade::sole()->status);
        $this->assertSame(Signal::STATUS_FAILED, $signal->fresh()->status);
    }
}
