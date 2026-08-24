<?php

namespace Lumia\Http;

use Lumia\Support\Arr;

/**
 * HTTP 请求对象。
 */
class Request
{
    /** @var array */
    protected $query = [];

    /** @var array */
    protected $request = [];

    /** @var array */
    protected $server = [];

    /** @var array */
    protected $cookies = [];

    /** @var array */
    protected $files = [];

    /** @var array 路由参数 */
    protected $routeParameters = [];

    /** @var string|null */
    protected $content;

    public function __construct(
        array $query = [],
        array $request = [],
        array $cookies = [],
        array $files = [],
        array $server = [],
        ?string $content = null
    ) {
        $this->query = $query;
        $this->request = $request;
        $this->cookies = $cookies;
        $this->files = $files;
        $this->server = $server;
        $this->content = $content;
    }

    /**
     * 从 PHP 超全局变量创建请求。
     */
    public static function capture(): self
    {
        $content = file_get_contents('php://input') ?: null;
        $request = $_POST;

        // JSON 请求体自动解析
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';

        if ($content !== null && stripos($contentType, 'json') !== false) {
            $decoded = json_decode($content, true);

            if (is_array($decoded)) {
                $request = array_merge($request, $decoded);
            }
        }

        return new static($_GET, $request, $_COOKIE, $_FILES, $_SERVER, $content);
    }

    public function method(): string
    {
        $method = strtoupper($this->server['REQUEST_METHOD'] ?? 'GET');

        // 表单无法发送 PUT/PATCH/DELETE，使用 _method 覆盖
        if ($method === 'POST') {
            $override = $this->request['_method'] ?? $this->server['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null;

            if ($override !== null) {
                $method = strtoupper($override);
            }
        }

        return $method;
    }

    public function isMethod(string $method): bool
    {
        return $this->method() === strtoupper($method);
    }

    /**
     * 请求路径，如 /login。
     */
    public function path(): string
    {
        $uri = $this->server['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $path = $path === false || $path === null ? '/' : $path;

        return '/'.trim(rawurldecode($path), '/');
    }

    public function fullUrl(): string
    {
        return $this->root().($this->server['REQUEST_URI'] ?? '/');
    }

    public function root(): string
    {
        $scheme = $this->isSecure() ? 'https' : 'http';
        $host = $this->server['HTTP_HOST'] ?? 'localhost';

        return $scheme.'://'.$host;
    }

    public function isSecure(): bool
    {
        $https = $this->server['HTTPS'] ?? '';

        return $https !== '' && strtolower($https) !== 'off';
    }

    public function ip(): string
    {
        return $this->server['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    public function userAgent(): string
    {
        return $this->server['HTTP_USER_AGENT'] ?? '';
    }

    public function header(string $key, $default = null)
    {
        $key = 'HTTP_'.strtoupper(str_replace('-', '_', $key));

        return $this->server[$key] ?? $default;
    }

    /**
     * 全部输入（query + body + 路由参数）。
     */
    public function all(): array
    {
        return array_merge($this->query, $this->request, $this->routeParameters);
    }

    /**
     * 读取单个输入，支持 "user.name" 点语法。
     *
     * @return mixed
     */
    public function input(string $key = null, $default = null)
    {
        $all = $this->all();

        if ($key === null) {
            return $all;
        }

        return Arr::get($all, $key, $default);
    }

    public function query(string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->query;
        }

        return Arr::get($this->query, $key, $default);
    }

    public function only(array $keys): array
    {
        $results = [];
        $all = $this->all();

        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) {
                $results[$key] = $all[$key];
            }
        }

        return $results;
    }

    public function except(array $keys): array
    {
        $all = $this->all();

        foreach ($keys as $key) {
            unset($all[$key]);
        }

        return $all;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    /**
     * 合并额外的输入（覆盖同名键）。
     */
    public function merge(array $input): self
    {
        $this->request = array_merge($this->request, $input);

        return $this;
    }

    /**
     * 整体替换输入，供 TrimStrings 一类的中间件使用。
     */
    public function replace(array $input): self
    {
        // 只覆盖 query / body 中已有的键，路由参数保持不变
        foreach ($input as $key => $value) {
            if (array_key_exists($key, $this->query)) {
                $this->query[$key] = $value;
            } else {
                $this->request[$key] = $value;
            }
        }

        return $this;
    }

    /**
     * 存在且不为空字符串。
     */
    public function filled(string $key): bool
    {
        $value = $this->input($key);

        return $value !== null && $value !== '' && $value !== [];
    }

    public function boolean(string $key, bool $default = false): bool
    {
        $value = $this->input($key, $default);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public function cookie(string $key, $default = null)
    {
        return $this->cookies[$key] ?? $default;
    }

    public function file(string $key)
    {
        return $this->files[$key] ?? null;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function json(string $key = null, $default = null)
    {
        $data = json_decode((string) $this->content, true) ?: [];

        if ($key === null) {
            return $data;
        }

        return Arr::get($data, $key, $default);
    }

    public function isJson(): bool
    {
        $contentType = $this->server['CONTENT_TYPE'] ?? '';

        return stripos($contentType, 'json') !== false;
    }

    /**
     * 客户端是否期望 JSON 响应。
     */
    public function wantsJson(): bool
    {
        if ($this->isJson() || $this->ajax()) {
            return true;
        }

        $accept = $this->header('Accept', '');

        return stripos($accept, 'application/json') !== false;
    }

    public function ajax(): bool
    {
        return strtolower((string) $this->header('X-Requested-With')) === 'xmlhttprequest';
    }

    public function setRouteParameters(array $parameters): void
    {
        $this->routeParameters = $parameters;
    }

    public function route(string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->routeParameters;
        }

        return $this->routeParameters[$key] ?? $default;
    }

    public function server(string $key = null, $default = null)
    {
        if ($key === null) {
            return $this->server;
        }

        return $this->server[$key] ?? $default;
    }

    /**
     * 允许 $request->email 的形式读取输入。
     *
     * @return mixed
     */
    public function __get(string $key)
    {
        return $this->input($key);
    }

    public function __isset(string $key): bool
    {
        return $this->has($key);
    }
}
