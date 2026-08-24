<?php

namespace Lumia\Session;

use Lumia\Support\Arr;
use Lumia\Support\Str;

/**
 * Session 封装：普通存取 + 闪存数据 + 旧输入 + CSRF 令牌。
 */
class Session
{
    /** @var bool */
    protected $started = false;

    /** @var array 上一次请求闪存进来的数据 */
    protected $flashed = [];

    /** @var array */
    protected $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
    }

    public function start(): void
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;
            $this->rotateFlash();

            return;
        }

        if (! empty($this->config['path']) && is_dir($this->config['path'])) {
            session_save_path($this->config['path']);
        }

        session_name($this->config['cookie'] ?? 'lumia_session');

        session_set_cookie_params([
            'lifetime' => (int) ($this->config['lifetime'] ?? 0),
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();

        $this->started = true;
        $this->rotateFlash();
        $this->ensureToken();
    }

    /**
     * 把上一次的闪存数据取出，并清空以便本次请求写入新的。
     */
    protected function rotateFlash(): void
    {
        $this->flashed = $_SESSION['_flash'] ?? [];
        $_SESSION['_flash'] = [];
    }

    protected function ensureToken(): void
    {
        if (empty($_SESSION['_token'])) {
            $_SESSION['_token'] = Str::random(40);
        }
    }

    /**
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        if (array_key_exists($key, $this->flashed)) {
            return $this->flashed[$key];
        }

        return Arr::get($_SESSION ?? [], $key, $default);
    }

    /**
     * @param  mixed  $value
     */
    public function put(string $key, $value): void
    {
        Arr::set($_SESSION, $key, $value);
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->flashed) || Arr::has($_SESSION ?? [], $key);
    }

    public function forget(string $key): void
    {
        unset($_SESSION[$key], $this->flashed[$key]);
    }

    /**
     * 取出并删除。
     *
     * @return mixed
     */
    public function pull(string $key, $default = null)
    {
        $value = $this->get($key, $default);
        $this->forget($key);

        return $value;
    }

    /**
     * 闪存数据，仅下一次请求可读。
     *
     * @param  mixed  $value
     */
    public function flash(string $key, $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }

    public function all(): array
    {
        return array_merge($_SESSION ?? [], $this->flashed);
    }

    public function flush(): void
    {
        $token = $_SESSION['_token'] ?? null;
        $_SESSION = [];

        if ($token !== null) {
            $_SESSION['_token'] = $token;
        }
    }

    /**
     * 重新生成 Session ID（登录后调用，防会话固定攻击）。
     */
    public function regenerate(bool $destroy = false): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id($destroy);
        }

        $_SESSION['_token'] = Str::random(40);
    }

    public function token(): string
    {
        if (empty($_SESSION['_token'])) {
            $this->ensureToken();
        }

        return $_SESSION['_token'];
    }

    /**
     * 恒定时间比较，避免时序侧信道。
     */
    public function verifyToken(?string $token): bool
    {
        return is_string($token) && hash_equals($this->token(), $token);
    }

    /**
     * 上一次请求闪存的旧输入。
     *
     * @return mixed
     */
    public function old(string $key = null, $default = null)
    {
        $old = $this->flashed['_old_input'] ?? [];

        if ($key === null) {
            return $old;
        }

        return Arr::get($old, $key, $default);
    }

    /**
     * 闪存的验证错误。
     */
    public function errors(): array
    {
        return $this->flashed['errors'] ?? [];
    }
}
