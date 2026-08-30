<?php

namespace App\Exceptions;

use RuntimeException;

class BrokerException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?array $response = null,
        public readonly ?int $status = null,
    ) {
        parent::__construct($message);
    }
}
