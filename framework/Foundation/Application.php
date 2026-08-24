<?php

namespace Lumia\Foundation;

use Lumia\Auth\AuthManager;
use Lumia\Container\Container;
use Lumia\Database\Connection;
use Lumia\Exceptions\Handler;
use Lumia\Http\Request;
use Lumia\Http\Response;
use Lumia\Routing\Router;
use Lumia\Session\Session;
use Lumia\Support\Config;
use Lumia\View\Factory as ViewFactory;

/**
 * 应用核心：装配容器、加载配置、启动 HTTP 生命周期。
 */
class Application extends Container
{
    const VERSION = '1.0.0';

    /** @var string */
    protected $basePath;

    /** @var bool */
    protected $booted = false;

    public function __construct(string $basePath)
    {
        $this->basePath = rtrim($basePath, '/\\');

        static::setInstance($this);

        $this->instance(self::class, $this);
        $this->instance(Container::class, $this);
        $this->alias(self::class, 'app');

        $this->registerCoreBindings();
    }

    /* ------------------------------------------------------------------ */
    /* 路径                                                                */
    /* ------------------------------------------------------------------ */

    public function basePath(string $path = ''): string
    {
        return $this->basePath.($path ? DIRECTORY_SEPARATOR.ltrim($path, '/\\') : '');
    }

    public function configPath(string $path = ''): string
    {
        return $this->basePath('config'.($path ? DIRECTORY_SEPARATOR.$path : ''));
    }

    public function storagePath(string $path = ''): string
    {
        return $this->basePath('storage'.($path ? DIRECTORY_SEPARATOR.$path : ''));
    }

    public function resourcePath(string $path = ''): string
    {
        return $this->basePath('resources'.($path ? DIRECTORY_SEPARATOR.$path : ''));
    }

    /* ------------------------------------------------------------------ */
    /* 装配                                                                */
    /* ------------------------------------------------------------------ */

    protected function registerCoreBindings(): void
    {
        // 配置
        $this->singleton('config', function () {
            $config = new Config();
            $config->loadFrom($this->configPath());

            return $config;
        });
        $this->alias('config', Config::class);

        // Session
        $this->singleton('session', function () {
            return new Session($this->make('config')->get('app.session', []));
        });
        $this->alias('session', Session::class);

        // 数据库
        $this->singleton('db', function () {
            return new Connection($this->make('config')->get('database', []));
        });
        $this->alias('db', Connection::class);

        // 视图
        $this->singleton('view', function () {
            return new ViewFactory(
                $this->resourcePath('views'),
                $this->storagePath('framework/views'),
                (bool) $this->make('config')->get('app.debug', false)
            );
        });
        $this->alias('view', ViewFactory::class);

        // 路由
        $this->singleton('router', function () {
            return new Router($this);
        });
        $this->alias('router', Router::class);

        // 认证
        $this->singleton('auth', function () {
            return new AuthManager(
                $this->make('session'),
                $this->make('config')->get('app.auth_model', \App\Models\User::class)
            );
        });
        $this->alias('auth', AuthManager::class);

        // 异常处理
        $this->singleton('exception.handler', function () {
            return new Handler($this);
        });
    }

    /**
     * 启动：加载配置、路由与中间件别名。
     */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }

        $config = $this->make('config');

        date_default_timezone_set($config->get('app.timezone', 'UTC'));

        $debug = (bool) $config->get('app.debug', false);
        error_reporting($debug ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_NOTICE);
        ini_set('display_errors', $debug ? '1' : '0');

        // 确保数据库连接可用（JSON 驱动会创建目录）
        $this->make('db');

        $router = $this->make('router');

        $router->pushMiddleware($config->get('app.middleware', []));

        foreach ($config->get('app.middleware_aliases', []) as $alias => $class) {
            $router->aliasMiddleware($alias, $class);
        }

        foreach (['web', 'api'] as $file) {
            $path = $this->basePath('routes'.DIRECTORY_SEPARATOR.$file.'.php');

            if (file_exists($path)) {
                $this->loadRoutes($path, $router, $file);
            }
        }

        $this->booted = true;
    }

    protected function loadRoutes(string $path, Router $router, string $group): void
    {
        // routes/api.php 自动带 /api 前缀
        if ($group === 'api') {
            $router->group(['prefix' => 'api'], function ($router) use ($path) {
                require $path;
            });

            return;
        }

        require $path;
    }

    /* ------------------------------------------------------------------ */
    /* HTTP 生命周期                                                       */
    /* ------------------------------------------------------------------ */

    public function handle(Request $request): Response
    {
        $this->instance(Request::class, $request);
        $this->alias(Request::class, 'request');

        try {
            $this->boot();
            $this->make('session')->start();

            $response = $this->make('router')->dispatch($request);
        } catch (\Throwable $e) {
            $response = $this->make('exception.handler')->render($request, $e);
        }

        return $response;
    }

    /**
     * 运行完整请求-响应周期。
     */
    public function run(?Request $request = null): void
    {
        $request = $request ?? Request::capture();

        $this->handle($request)->send();
    }

    public function version(): string
    {
        return static::VERSION;
    }

    public function isDebug(): bool
    {
        return (bool) $this->make('config')->get('app.debug', false);
    }
}
