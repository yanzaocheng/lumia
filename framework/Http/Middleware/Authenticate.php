<?php

namespace Lumia\Http\Middleware;

use Closure;
use Lumia\Auth\AuthManager;
use Lumia\Exceptions\HttpException;
use Lumia\Http\Request;

/**
 * 要求已登录，否则跳转登录页或返回 401。
 */
class Authenticate
{
    /** @var AuthManager */
    protected $auth;

    public function __construct(AuthManager $auth)
    {
        $this->auth = $auth;
    }

    public function handle(Request $request, Closure $next)
    {
        if ($this->auth->check()) {
            return $next($request);
        }

        if ($request->wantsJson()) {
            throw new HttpException(401, '请先登录。');
        }

        return redirect('/login')->with('status', '请先登录后再访问该页面。');
    }
}
