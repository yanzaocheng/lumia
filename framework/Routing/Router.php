<?php

namespace Lumia\Routing;

use Closure;
use Lumia\Container\Container;
use Lumia\Http\Request;
use Lumia\Http\Response;
use Lumia\Http\JsonResponse;
use Lumia\Exceptions\HttpException;

/**
 * 路由器：注册路由、匹配请求、执行中间件管道与控制器。
 */
class Router
{
    /** @var Container */
    protected $container;

    /** @var Route[] */
    protected $routes = [];

    /** @var array<string, Route> */
    protected $namedRoutes = [];

    /** @var array<string, string> 中间件别名 => 类名 */
    protected $middlewareAliases = [];

    /** @var string[] 全局中间件，所有请求都会经过 */
    protected $globalMiddleware = [];

    /** @var array 当前分组属性栈 */
    protected $groupStack = [];

    /** @var Route|null 当前匹配到的路由 */
    protected $current;

    public function __construct(Container $container)
    {
        $this->container = $container;
    }

    public function get(string $uri, $action): Route
    {
        return $this->addRoute(['GET', 'HEAD'], $uri, $action);
    }

    public function post(string $uri, $action): Route
    {
        return $this->addRoute(['POST'], $uri, $action);
    }

    public function put(string $uri, $action): Route
    {
        return $this->addRoute(['PUT'], $uri, $action);
    }

    public function patch(string $uri, $action): Route
    {
        return $this->addRoute(['PATCH'], $uri, $action);
    }

    public function delete(string $uri, $action): Route
    {
        return $this->addRoute(['DELETE'], $uri, $action);
    }

    public function any(string $uri, $action): Route
    {
        return $this->addRoute(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'], $uri, $action);
    }

    /**
     * 直接渲染视图的快捷路由。
     */
    public function view(string $uri, string $view, array $data = []): Route
    {
        return $this->get($uri, function () use ($view, $data) {
            return $this->container->make('view')->make($view, $data);
        });
    }

    /**
     * @param  mixed  $action
     */
    protected function addRoute(array $methods, string $uri, $action): Route
    {
        $attributes = $this->mergeGroupAttributes();

        if ($attributes['prefix'] !== '') {
            $uri = '/'.trim($attributes['prefix'], '/').'/'.trim($uri, '/');
        }

        if (is_string($action) && isset($attributes['namespace']) && strpos($action, '\\') !== 0) {
            $action = $attributes['namespace'].'\\'.$action;
        }

        $route = new Route($methods, $uri, $action);

        if ($attributes['middleware']) {
            $route->middleware($attributes['middleware']);
        }

        $this->routes[] = $route;

        return $route;
    }

    /**
     * 路由分组。
     */
    public function group(array $attributes, Closure $callback): void
    {
        $this->groupStack[] = $attributes;

        $callback($this);

        array_pop($this->groupStack);
    }

    protected function mergeGroupAttributes(): array
    {
        $prefix = '';
        $middleware = [];
        $namespace = null;

        foreach ($this->groupStack as $group) {
            if (isset($group['prefix'])) {
                $prefix .= '/'.trim($group['prefix'], '/');
            }

            if (isset($group['middleware'])) {
                $middleware = array_merge($middleware, (array) $group['middleware']);
            }

            if (isset($group['namespace'])) {
                $namespace = $group['namespace'];
            }
        }

        return ['prefix' => $prefix, 'middleware' => $middleware, 'namespace' => $namespace];
    }

    /**
     * 注册中间件别名。
     */
    public function aliasMiddleware(string $name, string $class): void
    {
        $this->middlewareAliases[$name] = $class;
    }

    /**
     * 追加全局中间件。
     *
     * @param  string|string[]  $middleware
     */
    public function pushMiddleware($middleware): void
    {
        $this->globalMiddleware = array_merge($this->globalMiddleware, (array) $middleware);
    }

    /**
     * 分发请求：匹配路由 -> 中间件管道 -> 控制器 -> 响应。
     */
    public function dispatch(Request $request): Response
    {
        $route = $this->findRoute($request);

        $this->current = $route;
        $request->setRouteParameters($route->parameters());

        $this->container->instance(Route::class, $route);

        return $this->runThroughPipeline(
            array_merge($this->globalMiddleware, $route->gatherMiddleware()),
            $request,
            function (Request $request) use ($route) {
                return $this->toResponse($this->runAction($route, $request));
            }
        );
    }

    protected function findRoute(Request $request): Route
    {
        $path = $request->path();
        $method = $request->method();
        $pathMatched = false;

        foreach ($this->routes as $route) {
            if (! $route->matchesUri($path)) {
                continue;
            }

            if (in_array($method, $route->methods(), true)) {
                return $route;
            }

            // 路径命中但方法不符，记录下来用于返回 405
            $pathMatched = true;
        }

        if ($pathMatched) {
            throw new HttpException(405, "请求方法 {$method} 不被支持。");
        }

        throw new HttpException(404, "未找到路由 [{$method} {$path}]。");
    }

    /**
     * 构建并执行中间件管道（洋葱模型）。
     */
    protected function runThroughPipeline(array $middleware, Request $request, Closure $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($middleware),
            function ($next, $item) {
                return function (Request $request) use ($next, $item) {
                    [$name, $parameters] = $this->parseMiddleware($item);

                    $class = $this->middlewareAliases[$name] ?? $name;
                    $instance = $this->container->make($class);

                    return $this->toResponse($instance->handle($request, $next, ...$parameters));
                };
            },
            $destination
        );

        return $this->toResponse($pipeline($request));
    }

    /**
     * 解析 "throttle:60,1" 形式的中间件参数。
     */
    protected function parseMiddleware(string $middleware): array
    {
        if (strpos($middleware, ':') === false) {
            return [$middleware, []];
        }

        [$name, $parameters] = explode(':', $middleware, 2);

        return [$name, explode(',', $parameters)];
    }

    /**
     * @return mixed
     */
    protected function runAction(Route $route, Request $request)
    {
        $action = $route->action();
        $parameters = $route->parameters();

        if ($action instanceof Closure) {
            return $this->container->call($action, $parameters);
        }

        // "Controller@method" 或 [Controller::class, 'method']
        if (is_string($action)) {
            $action = strpos($action, '@') !== false
                ? explode('@', $action, 2)
                : [$action, '__invoke'];
        }

        return $this->container->call($action, $parameters);
    }

    /**
     * 把控制器返回值规整为 Response。
     *
     * @param  mixed  $result
     */
    public function toResponse($result): Response
    {
        if ($result instanceof Response) {
            return $result;
        }

        if ($result instanceof \Lumia\View\View) {
            return new Response($result->render());
        }

        if (is_array($result) || $result instanceof \JsonSerializable) {
            return new JsonResponse($result);
        }

        if (is_object($result) && method_exists($result, 'toArray')) {
            return new JsonResponse($result->toArray());
        }

        if ($result === null) {
            return new Response('', 204);
        }

        return new Response((string) $result);
    }

    /**
     * 按名称查找路由并生成 URL。
     *
     * @param  array|string|int  $parameters
     */
    public function route(string $name, $parameters = []): string
    {
        if (! isset($this->namedRoutes[$name])) {
            $this->refreshNamedRoutes();
        }

        if (! isset($this->namedRoutes[$name])) {
            throw new \InvalidArgumentException("未定义名为 [{$name}] 的路由。");
        }

        return $this->namedRoutes[$name]->toUrl($parameters);
    }

    protected function refreshNamedRoutes(): void
    {
        foreach ($this->routes as $route) {
            if ($route->getName() !== null) {
                $this->namedRoutes[$route->getName()] = $route;
            }
        }
    }

    /** @return Route[] */
    public function getRoutes(): array
    {
        return $this->routes;
    }

    public function current(): ?Route
    {
        return $this->current;
    }
}
