<?php

declare(strict_types=1);

namespace CredPal\Connect;

/** Every API error. Branch on getErrorCode(), which is stable; the message is for developers. */
class CredPalException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $type,
        private readonly string $errorCode,
        private readonly int $statusCode,
        private readonly ?string $param = null,
        private readonly ?string $requestId = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getParam(): ?string
    {
        return $this->param;
    }

    public function getRequestId(): ?string
    {
        return $this->requestId;
    }
}
