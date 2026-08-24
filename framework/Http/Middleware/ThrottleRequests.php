<?php

namespace Lumia\Http\Middleware;

use Closure;
use Lumia\Exceptions\HttpException;
use Lumia\Http\Request;

/**
 * 简易限流：throttle:次数,分钟数
 *
 * 计数按「IP + 路径」分桶，存放在 storage/framework/cache 下的 JSON 文件里，
 * 用于给登录接口挡住暴力破解。
 */
class ThrottleRequests
{
    /** @var string */
    protected $path;

    public function __construct()
    {
        $this->path = storage_path('framework'.DIRECTORY_SEPARATOR.'cache');

        if (! is_dir($this->path)) {
            mkdir($this->path, 0777, true);
        }
    }

    public function handle(Request $request, Closure $next, $maxAttempts = 60, $decayMinutes = 1)
    {
        $key = sha1($request->ip().'|'.$request->path());
        $file = $this->path.DIRECTORY_SEPARATOR.'throttle_'.$key.'.json';

        $now = time();
        $window = (int) $decayMinutes * 60;

        $bucket = ['hits' => 0, 'reset' => $now + $window];

        if (file_exists($file)) {
            $stored = json_decode((string) file_get_contents($file), true);

            if (is_array($stored) && ($stored['reset'] ?? 0) > $now) {
                $bucket = $stored;
            }
        }

        $bucket['hits']++;

        file_put_contents($file, json_encode($bucket), LOCK_EX);

        $remaining = (int) $maxAttempts - $bucket['hits'];

        if ($remaining < 0) {
            $seconds = max(1, $bucket['reset'] - $now);

            throw new HttpException(429, "操作过于频繁，请在 {$seconds} 秒后重试。", [
                'Retry-After' => (string) $seconds,
            ]);
        }

        $response = $next($request);

        return $response->withHeaders([
            'X-RateLimit-Limit' => (string) $maxAttempts,
            'X-RateLimit-Remaining' => (string) max(0, $remaining),
        ]);
    }
}
