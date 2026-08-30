<?php

namespace Tests\Feature;

use App\Exceptions\BrokerException;
use App\Models\OrderAuditLog;
use App\Services\Trading\OrderRequest;
use App\Services\Upstox\OrderService;
use App\Services\Upstox\UpstoxAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private function request(): OrderRequest
    {
        return new OrderRequest(
            symbol: 'RELIANCE',
            instrumentKey: 'NSE_EQ|INE002A01018',
            side: 'BUY',
            quantity: 10,
            price: 2500.0,
        );
    }

    private function goLive(): void
    {
        config()->set('trading.paper_trading', false);
        app(UpstoxAuthService::class)->store('test-token');
    }

    public function test_paper_mode_never_calls_the_broker(): void
    {
        config()->set('trading.paper_trading', true);
        Http::fake();

        $result = app(OrderService::class)->place($this->request());

        Http::assertNothingSent();
        $this->assertTrue($result['paper']);
        $this->assertStringStartsWith('paper-', $result['order_id']);
    }

    public function test_paper_orders_are_still_audited(): void
    {
        config()->set('trading.paper_trading', true);

        app(OrderService::class)->place($this->request());

        $log = OrderAuditLog::sole();
        $this->assertSame('place', $log->action);
        $this->assertSame('RELIANCE', $log->symbol);
        $this->assertTrue($log->is_paper);
        $this->assertTrue($log->successful);
        $this->assertSame(10, $log->request['quantity']);
    }

    public function test_live_mode_posts_to_upstox_and_returns_the_order_id(): void
    {
        $this->goLive();

        Http::fake([
            '*/order/place' => Http::response(['status' => 'success', 'data' => ['order_id' => '240101010101']]),
        ]);

        $result = app(OrderService::class)->place($this->request());

        $this->assertFalse($result['paper']);
        $this->assertSame('240101010101', $result['order_id']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/order/place')
                && $request['transaction_type'] === 'BUY'
                && $request['quantity'] === 10
                && $request->hasHeader('Authorization', 'Bearer test-token');
        });

        $this->assertTrue(OrderAuditLog::sole()->successful);
    }

    public function test_a_rejected_order_throws_and_is_audited_as_a_failure(): void
    {
        $this->goLive();

        Http::fake([
            '*/order/place' => Http::response([
                'status' => 'error',
                'errors' => [['message' => 'Insufficient funds']],
            ], 400),
        ]);

        $this->expectException(BrokerException::class);

        try {
            app(OrderService::class)->place($this->request());
        } finally {
            $log = OrderAuditLog::sole();
            $this->assertFalse($log->successful);
            $this->assertStringContainsString('Insufficient funds', $log->message);
        }
    }

    public function test_a_success_response_without_an_order_id_is_treated_as_a_failure(): void
    {
        $this->goLive();

        Http::fake(['*/order/place' => Http::response(['status' => 'success', 'data' => []])]);

        $this->expectException(BrokerException::class);

        app(OrderService::class)->place($this->request());
    }

    public function test_cancel_hits_the_broker_in_live_mode(): void
    {
        $this->goLive();

        Http::fake(['*/order/cancel*' => Http::response(['status' => 'success', 'data' => ['order_id' => 'abc']])]);

        app(OrderService::class)->cancel('abc');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/order/cancel'));
    }

    public function test_limit_orders_carry_the_price_and_market_orders_do_not(): void
    {
        $limit = new OrderRequest(
            symbol: 'RELIANCE',
            instrumentKey: 'NSE_EQ|INE002A01018',
            side: 'BUY',
            quantity: 5,
            price: 2500.0,
            orderType: 'LIMIT',
        );

        $this->assertSame(2500.0, $limit->toUpstoxPayload()['price']);
        $this->assertSame(0, $this->request()->toUpstoxPayload()['price']);
    }
}
