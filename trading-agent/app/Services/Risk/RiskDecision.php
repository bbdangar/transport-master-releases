<?php

namespace App\Services\Risk;

class RiskDecision
{
    private function __construct(
        public readonly bool $allowed,
        public readonly ?string $reason = null,
    ) {}

    public static function allow(): self
    {
        return new self(true);
    }

    public static function block(string $reason): self
    {
        return new self(false, $reason);
    }

    public function blocked(): bool
    {
        return ! $this->allowed;
    }
}
