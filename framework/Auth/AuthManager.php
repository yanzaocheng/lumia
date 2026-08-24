<?php

namespace Lumia\Auth;

use Lumia\Database\Model;
use Lumia\Session\Session;

/**
 * 基于 Session 的认证守卫。
 */
class AuthManager
{
    /** @var Session */
    protected $session;

    /** @var string 用户模型类 */
    protected $model;

    /** @var Model|null 本次请求已解析的用户 */
    protected $user;

    /** @var bool 是否已尝试解析过用户 */
    protected $resolved = false;

    public function __construct(Session $session, string $model)
    {
        $this->session = $session;
        $this->model = $model;
    }

    /**
     * 尝试用凭证登录。
     */
    public function attempt(array $credentials, bool $remember = false): bool
    {
        $password = $credentials['password'] ?? '';
        unset($credentials['password']);

        if ($credentials === [] || $password === '') {
            return false;
        }

        $query = $this->model::query();

        foreach ($credentials as $column => $value) {
            $query->where($column, '=', $value);
        }

        $user = $query->first();

        if ($user === null) {
            // 即便用户不存在也走一次哈希校验，避免通过响应耗时枚举账号
            password_verify($password, '$2y$10$invalidinvalidinvalidinvalidinvalidinvalidinvalidinvalidinv');

            return false;
        }

        if (! password_verify($password, $user->password)) {
            return false;
        }

        $this->login($user, $remember);

        return true;
    }

    public function login(Model $user, bool $remember = false): void
    {
        // 防会话固定：登录后换新的 Session ID
        $this->session->regenerate();
        $this->session->put('_auth_id', $user->getKey());

        if ($remember) {
            $this->session->put('_auth_remember', true);
        }

        $this->user = $user;
        $this->resolved = true;
    }

    public function logout(): void
    {
        $this->session->forget('_auth_id');
        $this->session->forget('_auth_remember');
        $this->session->regenerate(true);

        $this->user = null;
        $this->resolved = true;
    }

    /**
     * 当前登录用户。
     */
    public function user(): ?Model
    {
        if ($this->resolved) {
            return $this->user;
        }

        $this->resolved = true;
        $id = $this->session->get('_auth_id');

        if ($id !== null) {
            $this->user = $this->model::find($id);
        }

        return $this->user;
    }

    public function id()
    {
        $user = $this->user();

        return $user ? $user->getKey() : null;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return ! $this->check();
    }

    /**
     * 密码哈希。
     */
    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
    }
}
