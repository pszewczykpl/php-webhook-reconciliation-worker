<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Http;

use RuntimeException;

final class HttpException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $statusCode = null,
        public readonly bool $transient = false,
    ) {
        parent::__construct($message);
    }
}
