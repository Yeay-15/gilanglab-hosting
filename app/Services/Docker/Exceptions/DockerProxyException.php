<?php

namespace App\Services\Docker\Exceptions;

use RuntimeException;

class DockerProxyException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly string $responseBody = '',
    ) {
        parent::__construct($message, $statusCode ?? 0);
    }
}
