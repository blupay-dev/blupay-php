<?php

declare(strict_types=1);

namespace BluPay\Sdk;

final class ApiException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($message);
    }
}
