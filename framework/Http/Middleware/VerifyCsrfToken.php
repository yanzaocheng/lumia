<?php

namespace Lumia\Http\Middleware;

use Closure;
use Lumia\Exceptions\HttpException;
use Lumia\Http\Request;
use Lumia\Session\Session;

/**
 * CSRF 校验：非读取请求必须携带有效令牌。
 */
class VerifyCsrfToken
{
    /** @var Session */
    protected $session;

    /** @var string[] 豁免路径（支持 * 通配） */
    protected $except = [];

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function handle(Request $request, Closure $next)
    {
        if ($this->shouldSkip($request) || $this->tokenMatches($request)) {
            return $next($request);
        }

        throw new HttpException(419, '页面已过期，请刷新后重试。');
    }

    protected function shouldSkip(Request $request): bool
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return true;
        }

        $path = $request->path();

        foreach (array_merge($this->except, config('app.csrf_except', [])) as $pattern) {
            $regex = '#^'.str_replace('\*', '.*', preg_quote('/'.trim($pattern, '/'), '#')).'$#';

            if (preg_match($regex, $path)) {
                return true;
            }
        }

        return false;
    }

    protected function tokenMatches(Request $request): bool
    {
        $token = $request->input('_token') ?: $request->header('X-CSRF-TOKEN');

        return $this->session->verifyToken(is_string($token) ? $token : null);
    }
}
