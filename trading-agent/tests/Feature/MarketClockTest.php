<?php

namespace Tests\Feature;

use App\Support\MarketClock;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class MarketClockTest extends TestCase
{
    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function at(string $datetime): MarketClock
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse($datetime, 'Asia/Kolkata'));

        return app(MarketClock::class);
    }

    public function test_the_session_window_is_evaluated_in_ist(): void
    {
        $this->assertFalse($this->at('2026-02-02 09:00:00')->isOpen());
        $this->assertTrue($this->at('2026-02-02 09:15:00')->isOpen());
        $this->assertTrue($this->at('2026-02-02 15:30:00')->isOpen());
        $this->assertFalse($this->at('2026-02-02 15:31:00')->isOpen());
    }

    public function test_weekends_are_closed(): void
    {
        $this->assertFalse($this->at('2026-01-31 11:00:00')->isOpen());   // Saturday
        $this->assertFalse($this->at('2026-02-01 11:00:00')->isOpen());   // Sunday
    }

    public function test_new_entries_stop_before_the_close(): void
    {
        $clock = $this->at('2026-02-02 15:10:00');

        $this->assertTrue($clock->isOpen());
        $this->assertFalse($clock->acceptsNewEntries());
    }

    public function test_an_utc_app_timezone_does_not_shift_the_session(): void
    {
        // 08:00 UTC is 13:30 IST — inside the session.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-02-02 08:00:00', 'UTC'));

        $this->assertTrue(app(MarketClock::class)->isOpen());
    }
}
