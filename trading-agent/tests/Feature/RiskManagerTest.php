<?php

namespace Tests\Feature;

use App\Models\Trade;
use App\Models\TradingState;
use App\Services\Risk\RiskManager;
use App\Services\Strategy\SignalCandidate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RiskManagerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Mid-session on a Monday, so the market-hours rail is satisfied.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 11:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function candidate(float $entry = 100.0, float $stop = 98.0, float $confidence = 0.9): SignalCandidate
    {
        return new SignalCandidate(
            symbol: 'RELIANCE',
            direction: 'long',
            entryPrice: $entry,
            stopLoss: $stop,
            target: $entry + (($entry - $stop) * 2),
            confidence: $confidence,
            rsi: 62.0,
            volumeRatio: 2.0,
            rangeHigh: $entry - 1,
            rangeLow: $stop + 1,
            generatedAt: now(),
        );
    }

    private function openTrade(string $symbol, array $attributes = []): Trade
    {
        return Trade::create(array_merge([
            'symbol' => $symbol,
            'instrument_key' => 'NSE_EQ|TEST',
            'side' => 'BUY',
            'quantity' => 10,
            'entry_price' => 100,
            'status' => Trade::STATUS_OPEN,
            'is_paper' => true,
        ], $attributes));
    }

    public function test_percent_sizing_divides_the_rupee_risk_by_the_stop_distance(): void
    {
        config()->set('trading.risk.sizing_mode', 'percent');
        config()->set('trading.risk.capital', 100000);
        config()->set('trading.risk.risk_percent_per_trade', 1.0);   // ₹1000 of risk
        config()->set('trading.risk.max_position_value', 1000000);

        // ₹2 of risk per share => 500 shares.
        $this->assertSame(500, app(RiskManager::class)->positionSize($this->candidate()));
    }

    public function test_fixed_sizing_divides_a_flat_amount_by_the_entry_price(): void
    {
        config()->set('trading.risk.sizing_mode', 'fixed');
        config()->set('trading.risk.fixed_amount_per_trade', 10000);
        config()->set('trading.risk.max_position_value', 1000000);

        $this->assertSame(100, app(RiskManager::class)->positionSize($this->candidate()));
    }

    public function test_the_notional_cap_clips_the_position_size(): void
    {
        config()->set('trading.risk.sizing_mode', 'percent');
        config()->set('trading.risk.capital', 100000);
        config()->set('trading.risk.risk_percent_per_trade', 1.0);
        config()->set('trading.risk.max_position_value', 25000);      // 250 shares at ₹100

        $this->assertSame(250, app(RiskManager::class)->positionSize($this->candidate()));
    }

    public function test_the_kill_switch_blocks_every_candidate(): void
    {
        $risk = app(RiskManager::class);
        $risk->disableAutoTrading('manual_kill_switch');

        $decision = $risk->check($this->candidate());

        $this->assertTrue($decision->blocked());
        $this->assertSame(RiskManager::REASON_KILL_SWITCH, $decision->reason);
    }

    public function test_a_daily_loss_halt_lifts_on_the_next_trading_day(): void
    {
        $risk = app(RiskManager::class);
        $risk->disableAutoTrading(RiskManager::REASON_DAILY_LOSS);

        $this->assertFalse($risk->autoTradingEnabled());

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-03 09:20:00', 'Asia/Kolkata'));

        $this->assertTrue($risk->autoTradingEnabled());
        $this->assertTrue(TradingState::current()->auto_trading_enabled);
    }

    public function test_a_manual_halt_does_not_lift_by_itself(): void
    {
        $risk = app(RiskManager::class);
        $risk->disableAutoTrading('manual_kill_switch');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-05 09:20:00', 'Asia/Kolkata'));

        $this->assertFalse($risk->autoTradingEnabled());
    }

    public function test_the_concurrency_cap_blocks_new_entries(): void
    {
        config()->set('trading.risk.max_concurrent_positions', 2);

        $this->openTrade('TCS');
        $this->openTrade('INFY');

        $decision = app(RiskManager::class)->check($this->candidate());

        $this->assertSame(RiskManager::REASON_MAX_CONCURRENT, $decision->reason);
    }

    public function test_a_symbol_already_in_play_is_not_re_entered(): void
    {
        config()->set('trading.risk.max_concurrent_positions', 5);

        $this->openTrade('RELIANCE');

        $this->assertSame(
            RiskManager::REASON_DUPLICATE,
            app(RiskManager::class)->check($this->candidate())->reason,
        );
    }

    public function test_low_confidence_candidates_are_blocked(): void
    {
        config()->set('trading.strategy.min_confidence', 0.6);

        $this->assertSame(
            RiskManager::REASON_LOW_CONFIDENCE,
            app(RiskManager::class)->check($this->candidate(confidence: 0.4))->reason,
        );
    }

    public function test_breaching_the_daily_loss_limit_trips_the_kill_switch(): void
    {
        config()->set('trading.risk.max_daily_loss', 1000);

        $this->openTrade('TCS', [
            'status' => Trade::STATUS_CLOSED,
            'exit_price' => 90,
            'pnl' => -1500,
            'closed_at' => now(),
        ]);

        $risk = app(RiskManager::class);
        $decision = $risk->check($this->candidate());

        $this->assertSame(RiskManager::REASON_DAILY_LOSS, $decision->reason);
        $this->assertFalse(TradingState::current()->auto_trading_enabled);
    }

    public function test_entries_are_blocked_outside_market_hours(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 16:30:00', 'Asia/Kolkata'));

        $this->assertSame(
            RiskManager::REASON_MARKET_CLOSED,
            app(RiskManager::class)->check($this->candidate())->reason,
        );
    }

    public function test_entries_are_blocked_after_the_last_entry_cutoff(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 15:10:00', 'Asia/Kolkata'));

        $this->assertSame(
            RiskManager::REASON_MARKET_CLOSED,
            app(RiskManager::class)->check($this->candidate())->reason,
        );
    }

    public function test_a_clean_candidate_is_allowed(): void
    {
        config()->set('trading.risk.max_concurrent_positions', 5);

        $this->assertTrue(app(RiskManager::class)->check($this->candidate())->allowed);
    }

    public function test_daily_pnl_combines_realised_and_marked_to_market_positions(): void
    {
        $this->openTrade('TCS', [
            'status' => Trade::STATUS_CLOSED,
            'exit_price' => 110,
            'pnl' => 100,
            'closed_at' => now(),
        ]);
        $this->openTrade('INFY', ['entry_price' => 100, 'quantity' => 5]);

        // 5 shares up ₹4 => ₹20 unrealised, on top of ₹100 realised.
        $this->assertSame(120.0, app(RiskManager::class)->dailyPnl(['INFY' => 104.0]));
    }
}
