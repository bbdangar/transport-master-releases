<?php

namespace Tests\Feature;

use App\Models\Signal;
use App\Models\Trade;
use App\Models\TradingState;
use App\Services\Upstox\UpstoxAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_renders_positions_and_mode(): void
    {
        config()->set('trading.paper_trading', true);

        Trade::create([
            'symbol' => 'RELIANCE',
            'instrument_key' => 'NSE_EQ|INE002A01018',
            'side' => 'BUY',
            'quantity' => 10,
            'entry_price' => 100,
            'stop_loss' => 98,
            'target' => 104,
            'status' => Trade::STATUS_OPEN,
            'is_paper' => true,
        ]);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('PAPER')
            ->assertSee('RELIANCE')
            ->assertSee('Halt trading');
    }

    public function test_the_dashboard_renders_without_a_broker_token(): void
    {
        Http::fake();

        $this->get('/dashboard')->assertOk()->assertSee('missing');

        // No token means no quote call should be attempted.
        Http::assertNothingSent();
    }

    public function test_the_kill_switch_halts_and_resumes_trading(): void
    {
        $this->post('/dashboard/auto-trading', ['enable' => 0])
            ->assertRedirect(route('trading.dashboard'));

        $this->assertFalse(TradingState::current()->auto_trading_enabled);
        $this->assertSame('manual_kill_switch', TradingState::current()->disabled_reason);

        $this->post('/dashboard/auto-trading', ['enable' => 1]);

        $this->assertTrue(TradingState::current()->fresh()->auto_trading_enabled);
    }

    public function test_the_signal_log_filters_by_status_and_symbol(): void
    {
        Signal::create([
            'symbol' => 'RELIANCE', 'direction' => 'long', 'entry_price' => 100, 'stop_loss' => 98,
            'target' => 104, 'confidence' => 0.8, 'status' => Signal::STATUS_EXECUTED, 'generated_at' => now(),
        ]);
        Signal::create([
            'symbol' => 'TCS', 'direction' => 'long', 'entry_price' => 300, 'stop_loss' => 295,
            'target' => 310, 'confidence' => 0.5, 'status' => Signal::STATUS_SKIPPED,
            'skip_reason' => 'confidence_below_minimum', 'generated_at' => now(),
        ]);

        $this->get('/dashboard/signals')->assertOk()->assertSee('RELIANCE')->assertSee('TCS');

        $this->get('/dashboard/signals?status=skipped')
            ->assertOk()
            ->assertSee('TCS')
            ->assertDontSee('RELIANCE');

        $this->get('/dashboard/signals?symbol=reliance')
            ->assertOk()
            ->assertSee('RELIANCE')
            ->assertDontSee('TCS');
    }

    public function test_a_dashboard_token_is_required_when_one_is_configured(): void
    {
        config()->set('trading.dashboard.token', 'sekret');

        $this->get('/dashboard')->assertForbidden();
        $this->get('/dashboard?token=wrong')->assertForbidden();
        $this->get('/dashboard?token=sekret')->assertOk();

        // The token is remembered for the rest of the session.
        $this->get('/dashboard')->assertOk();
    }

    public function test_the_upstox_callback_stores_the_token(): void
    {
        config()->set('trading.upstox.client_id', 'cid');
        config()->set('trading.upstox.client_secret', 'secret');
        config()->set('trading.upstox.redirect_uri', 'http://localhost/broker/upstox/callback');

        Http::fake(['*/login/authorization/token' => Http::response([
            'access_token' => 'fresh-token',
            'user_id' => 'UP1234',
        ])]);

        $this->get('/broker/upstox/callback?code=auth-code')
            ->assertRedirect(route('trading.dashboard'));

        $this->assertTrue(app(UpstoxAuthService::class)->hasValidToken());
    }

    public function test_a_failed_token_exchange_reports_back_to_the_dashboard(): void
    {
        config()->set('trading.upstox.client_id', 'cid');
        config()->set('trading.upstox.client_secret', 'secret');
        config()->set('trading.upstox.redirect_uri', 'http://localhost/broker/upstox/callback');

        Http::fake(['*/login/authorization/token' => Http::response(
            ['errors' => [['message' => 'Invalid code']]], 400
        )]);

        $this->get('/broker/upstox/callback?code=bad')
            ->assertRedirect(route('trading.dashboard'))
            ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Invalid code'));

        $this->assertFalse(app(UpstoxAuthService::class)->hasValidToken());
    }

    public function test_the_root_url_redirects_to_the_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }
}
