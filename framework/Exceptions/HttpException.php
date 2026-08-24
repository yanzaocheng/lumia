<?php

namespace Lumia\Exceptions;

class HttpException extends \Exception
{
    /** @var int */
    protected $statusCode;

    /** @var array<string, string> */
    protected $headers;

    public function __construct(int $statusCode, string $message = '', array $headers = [], ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);

        $this->statusCode = $statusCode;
        $this->headers = $headers;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }
}
