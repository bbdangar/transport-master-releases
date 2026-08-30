<?php

namespace Tests\Feature;

use App\Exceptions\BrokerException;
use App\Models\BrokerToken;
use App\Services\Upstox\UpstoxAuthService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpstoxAuthServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_tokens_expire_at_the_next_0330_ist_cutoff(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 10:00:00', 'Asia/Kolkata'));

        $token = app(UpstoxAuthService::class)->store('tok');

        $this->assertSame(
            '2026-02-03 03:30:00',
            $token->expires_at->setTimezone('Asia/Kolkata')->toDateTimeString(),
        );
    }

    public function test_a_token_issued_before_the_cutoff_expires_the_same_morning(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 02:00:00', 'Asia/Kolkata'));

        $token = app(UpstoxAuthService::class)->store('tok');

        $this->assertSame(
            '2026-02-02 03:30:00',
            $token->expires_at->setTimezone('Asia/Kolkata')->toDateTimeString(),
        );
    }

    public function test_reading_an_expired_token_fails_loudly(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 10:00:00', 'Asia/Kolkata'));
        $auth = app(UpstoxAuthService::class);
        $auth->store('tok');

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-03 09:00:00', 'Asia/Kolkata'));

        $this->assertFalse($auth->hasValidToken());

        $this->expectException(BrokerException::class);
        $auth->accessToken();
    }

    public function test_missing_credentials_are_reported_rather_than_building_a_broken_url(): void
    {
        config()->set('trading.upstox.client_id', null);

        $this->expectException(BrokerException::class);

        app(UpstoxAuthService::class)->authorizationUrl();
    }

    public function test_storing_a_token_replaces_the_previous_one(): void
    {
        $auth = app(UpstoxAuthService::class);
        $auth->store('first');
        $auth->store('second');

        $this->assertSame(1, BrokerToken::count());
        $this->assertSame('second', $auth->accessToken());
    }
}
