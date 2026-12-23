<?php

namespace App\Services\Caddy\Exceptions;

use RuntimeException;

class CaddyAdminException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly string $responseBody = '',
    ) {
        parent::__construct($message, $statusCode ?? 0);
    }
}
