<?php

namespace Lumia\Http\Middleware;

use Closure;
use Lumia\Auth\AuthManager;
use Lumia\Http\JsonResponse;
use Lumia\Http\Request;

/**
 * 已登录用户不应再访问登录/注册页。
 */
class RedirectIfAuthenticated
{
    /** @var AuthManager */
    protected $auth;

    public function __construct(AuthManager $auth)
    {
        $this->auth = $auth;
    }

    public function handle(Request $request, Closure $next)
    {
        if (! $this->auth->check()) {
            return $next($request);
        }

        if ($request->wantsJson()) {
            return new JsonResponse(['code' => 0, 'message' => '您已登录。', 'data' => null]);
        }

        return redirect('/home');
    }
}
