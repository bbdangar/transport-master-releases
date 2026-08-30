<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Trading-session helper. Everything is evaluated in the exchange timezone
 * (IST by default) regardless of what the app timezone is set to.
 */
class MarketClock
{
    public function timezone(): string
    {
        return config('trading.timezone');
    }

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone());
    }

    public function isWeekday(?CarbonInterface $at = null): bool
    {
        $at = $this->localise($at);

        return ! $at->isSaturday() && ! $at->isSunday();
    }

    public function isOpen(?CarbonInterface $at = null): bool
    {
        $at = $this->localise($at);

        return $this->isWeekday($at)
            && $at->betweenIncluded($this->sessionOpen($at), $this->sessionClose($at));
    }

    /** True while new entries are still allowed (before the last-entry cutoff). */
    public function acceptsNewEntries(?CarbonInterface $at = null): bool
    {
        $at = $this->localise($at);

        return $this->isOpen($at) && $at->lessThanOrEqualTo($this->lastEntry($at));
    }

    public function sessionOpen(?CarbonInterface $at = null): CarbonImmutable
    {
        return $this->at(config('trading.session.open'), $at);
    }

    public function sessionClose(?CarbonInterface $at = null): CarbonImmutable
    {
        return $this->at(config('trading.session.close'), $at);
    }

    public function lastEntry(?CarbonInterface $at = null): CarbonImmutable
    {
        return $this->at(config('trading.session.last_entry'), $at);
    }

    private function at(string $time, ?CarbonInterface $day = null): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $this->localise($day)->setTime($hour, $minute);
    }

    private function localise(?CarbonInterface $at = null): CarbonImmutable
    {
        return $at
            ? CarbonImmutable::instance($at->toDateTime())->setTimezone($this->timezone())
            : $this->now();
    }
}
