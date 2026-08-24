<?php

namespace Lumia\Http;

/**
 * HTTP 响应对象。
 */
class Response
{
    /** @var string */
    protected $content = '';

    /** @var int */
    protected $status = 200;

    /** @var array<string, string> */
    protected $headers = [];

    /** @var array<int, array> 待发送的 Cookie */
    protected $cookies = [];

    /** @var array<int, string> */
    protected static $statusTexts = [
        200 => 'OK',
        201 => 'Created',
        204 => 'No Content',
        301 => 'Moved Permanently',
        302 => 'Found',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        419 => 'Page Expired',
        422 => 'Unprocessable Entity',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
    ];

    public function __construct(string $content = '', int $status = 200, array $headers = [])
    {
        $this->content = $content;
        $this->status = $status;
        $this->headers = $headers;
    }

    public function setContent(string $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function status(int $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function header(string $key, string $value): self
    {
        $this->headers[$key] = $value;

        return $this;
    }

    public function withHeaders(array $headers): self
    {
        $this->headers = array_merge($this->headers, $headers);

        return $this;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function cookie(string $name, string $value, int $minutes = 0, string $path = '/'): self
    {
        $this->cookies[] = [
            'name' => $name,
            'value' => $value,
            'expires' => $minutes === 0 ? 0 : time() + ($minutes * 60),
            'path' => $path,
        ];

        return $this;
    }

    /**
     * 输出响应到客户端。
     */
    public function send(): void
    {
        if (! headers_sent()) {
            $text = static::$statusTexts[$this->status] ?? 'Unknown';
            header(sprintf('HTTP/1.1 %s %s', $this->status, $text), true, $this->status);

            if (! isset($this->headers['Content-Type'])) {
                $this->headers['Content-Type'] = 'text/html; charset=UTF-8';
            }

            foreach ($this->headers as $key => $value) {
                header($key.': '.$value, true);
            }

            foreach ($this->cookies as $cookie) {
                setcookie($cookie['name'], $cookie['value'], [
                    'expires' => $cookie['expires'],
                    'path' => $cookie['path'],
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
        }

        echo $this->content;
    }

    public function __toString(): string
    {
        return $this->content;
    }
}
