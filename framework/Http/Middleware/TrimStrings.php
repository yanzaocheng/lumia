<?php

namespace Lumia\Http\Middleware;

use Closure;
use Lumia\Http\Request;

/**
 * 去掉输入字符串两端的空白。
 *
 * 用户复制粘贴邮箱时很容易带上空格，让它在进入验证器之前就被清理掉。
 * 密码不做处理 —— 空格可能是密码的一部分。
 */
class TrimStrings
{
    /** @var string[] 不做处理的字段 */
    protected $except = [
        'password',
        'password_confirmation',
        'current_password',
        '_token',
    ];

    public function handle(Request $request, Closure $next)
    {
        $request->replace($this->clean($request->all()));

        return $next($request);
    }

    protected function clean(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array($key, $this->except, true)) {
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->clean($value);
            } elseif (is_string($value)) {
                $data[$key] = trim($value);
            }
        }

        return $data;
    }
}
