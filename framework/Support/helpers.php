<?php

use Lumia\Auth\AuthManager;
use Lumia\Container\Container;
use Lumia\Foundation\Application;
use Lumia\Http\JsonResponse;
use Lumia\Http\RedirectResponse;
use Lumia\Http\Request;
use Lumia\Http\Response;
use Lumia\Session\Session;
use Lumia\View\View;

if (! function_exists('app')) {
    /**
     * 取应用实例或从容器解析服务。
     *
     * @return mixed|Application
     */
    function app(?string $abstract = null, array $parameters = [])
    {
        $app = Container::getInstance();

        return $abstract === null ? $app : $app->make($abstract, $parameters);
    }
}

if (! function_exists('config')) {
    /**
     * @param  mixed  $default
     * @return mixed
     */
    function config(?string $key = null, $default = null)
    {
        $config = app('config');

        return $key === null ? $config : $config->get($key, $default);
    }
}

if (! function_exists('e')) {
    /**
     * HTML 转义。
     *
     * @param  mixed  $value
     */
    function e($value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }
}

if (! function_exists('view')) {
    /**
     * @return View|\Lumia\View\Factory
     */
    function view(?string $name = null, array $data = [])
    {
        $factory = app('view');

        return $name === null ? $factory : $factory->make($name, $data);
    }
}

if (! function_exists('response')) {
    function response(string $content = '', int $status = 200, array $headers = []): Response
    {
        return new Response($content, $status, $headers);
    }
}

if (! function_exists('json')) {
    /**
     * @param  mixed  $data
     */
    function json($data = [], int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse($data, $status, $headers);
    }
}

if (! function_exists('redirect')) {
    function redirect(string $url, int $status = 302): RedirectResponse
    {
        return (new RedirectResponse($url, $status))->setSession(app('session'));
    }
}

if (! function_exists('back')) {
    function back(): RedirectResponse
    {
        $request = app()->bound('request') ? app('request') : null;
        $referer = $request ? $request->header('Referer', '/') : '/';

        return redirect($referer);
    }
}

if (! function_exists('session')) {
    /**
     * @param  string|null  $key
     * @param  mixed  $default
     * @return mixed|Session
     */
    function session($key = null, $default = null)
    {
        $session = app('session');

        if ($key === null) {
            return $session;
        }

        if (is_array($key)) {
            foreach ($key as $k => $value) {
                $session->put($k, $value);
            }

            return $session;
        }

        return $session->get($key, $default);
    }
}

if (! function_exists('auth')) {
    function auth(): AuthManager
    {
        return app('auth');
    }
}

if (! function_exists('request')) {
    /**
     * @param  string|null  $key
     * @param  mixed  $default
     * @return mixed|Request
     */
    function request($key = null, $default = null)
    {
        $request = app('request');

        return $key === null ? $request : $request->input($key, $default);
    }
}

if (! function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return app('session')->token();
    }
}

if (! function_exists('old')) {
    /**
     * @param  mixed  $default
     * @return mixed
     */
    function old(?string $key = null, $default = null)
    {
        return app('session')->old($key, $default);
    }
}

if (! function_exists('errors')) {
    function errors(): array
    {
        return app('session')->errors();
    }
}

if (! function_exists('route')) {
    /**
     * 按名称生成 URL。
     *
     * @param  array|string|int  $parameters
     */
    function route(string $name, $parameters = []): string
    {
        return app('router')->route($name, $parameters);
    }
}

if (! function_exists('url')) {
    function url(string $path = ''): string
    {
        return '/'.ltrim($path, '/');
    }
}

if (! function_exists('asset')) {
    /**
     * 静态资源 URL，附带文件修改时间以破除缓存。
     */
    function asset(string $path): string
    {
        $path = '/'.ltrim($path, '/');
        $file = app()->basePath('public'.str_replace('/', DIRECTORY_SEPARATOR, $path));

        return file_exists($file) ? $path.'?v='.filemtime($file) : $path;
    }
}

if (! function_exists('db')) {
    /**
     * @return \Lumia\Database\Connection|\Lumia\Database\QueryBuilder
     */
    function db(?string $table = null)
    {
        $connection = app('db');

        return $table === null ? $connection : $connection->table($table);
    }
}

if (! function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        return app()->basePath($path);
    }
}

if (! function_exists('storage_path')) {
    function storage_path(string $path = ''): string
    {
        return app()->storagePath($path);
    }
}

if (! function_exists('abort')) {
    /**
     * 中断请求并抛出 HTTP 异常。
     */
    function abort(int $status, string $message = ''): void
    {
        throw new \Lumia\Exceptions\HttpException($status, $message);
    }
}

if (! function_exists('validator')) {
    function validator(array $data, array $rules, array $messages = [], array $attributes = []): \Lumia\Validation\Validator
    {
        return \Lumia\Validation\Validator::make($data, $rules, $messages, $attributes);
    }
}

if (! function_exists('bcrypt')) {
    function bcrypt(string $value): string
    {
        return AuthManager::hash($value);
    }
}

if (! function_exists('dd')) {
    /**
     * 打印并终止。
     */
    function dd(...$values): void
    {
        echo '<pre style="background:#0f172a;color:#e2e8f0;padding:20px;border-radius:8px;'
            .'font-family:ui-monospace,Consolas,monospace;font-size:13px">';

        foreach ($values as $value) {
            var_dump($value);
        }

        echo '</pre>';

        exit(1);
    }
}
