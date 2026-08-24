<?php

namespace Lumia\Routing;

/**
 * 单条路由定义。
 */
class Route
{
    /** @var string[] */
    protected $methods;

    /** @var string 形如 /users/{id} */
    protected $uri;

    /** @var mixed 闭包或 [Controller::class, 'method'] */
    protected $action;

    /** @var string[] */
    protected $middleware = [];

    /** @var string|null */
    protected $name;

    /** @var array<string, string> 匹配到的路由参数 */
    protected $parameters = [];

    /** @var array<string, string> 参数正则约束 */
    protected $wheres = [];

    /**
     * @param  mixed  $action
     */
    public function __construct(array $methods, string $uri, $action)
    {
        $this->methods = $methods;
        $this->uri = '/'.trim($uri, '/');
        $this->action = $action;
    }

    public function methods(): array
    {
        return $this->methods;
    }

    public function uri(): string
    {
        return $this->uri;
    }

    /**
     * @return mixed
     */
    public function action()
    {
        return $this->action;
    }

    /**
     * 追加中间件。
     *
     * @param  string|string[]  $middleware
     */
    public function middleware($middleware): self
    {
        $this->middleware = array_merge($this->middleware, (array) $middleware);

        return $this;
    }

    public function gatherMiddleware(): array
    {
        return array_values(array_unique($this->middleware));
    }

    public function name(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /**
     * 为路由参数添加正则约束。
     */
    public function where(string $parameter, string $pattern): self
    {
        $this->wheres[$parameter] = $pattern;

        return $this;
    }

    /**
     * 判断路由是否匹配给定的方法与路径。
     */
    public function matches(string $method, string $path): bool
    {
        return in_array($method, $this->methods, true) && $this->matchesUri($path);
    }

    /**
     * 仅匹配路径（忽略请求方法），匹配成功时提取路由参数。
     */
    public function matchesUri(string $path): bool
    {
        if (! preg_match($this->compile(), $path, $matches)) {
            return false;
        }

        $this->parameters = [];

        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $this->parameters[$key] = $value;
            }
        }

        return true;
    }

    /**
     * 将 URI 模板编译为正则：/users/{id} => #^/users/(?P<id>[^/]+)$#
     */
    protected function compile(): string
    {
        $pattern = preg_replace_callback('/\{(\w+)(\?)?\}/', function ($matches) {
            $name = $matches[1];
            $optional = isset($matches[2]);
            $constraint = $this->wheres[$name] ?? '[^/]+';

            return $optional
                ? '(?:/(?P<'.$name.'>'.$constraint.'))?'
                : '(?P<'.$name.'>'.$constraint.')';
        }, $this->uri);

        // 可选参数已自行处理前导斜杠
        $pattern = str_replace('/(?:/', '(?:/', $pattern);

        return '#^'.$pattern.'$#u';
    }

    public function parameters(): array
    {
        return $this->parameters;
    }

    /**
     * 用给定参数生成该路由的 URL。
     *
     * @param  array|string|int  $parameters
     */
    public function toUrl($parameters = []): string
    {
        $parameters = is_array($parameters) ? $parameters : ['id' => $parameters];

        $uri = preg_replace_callback('/\{(\w+)(\?)?\}/', function ($matches) use (&$parameters) {
            $name = $matches[1];

            if (array_key_exists($name, $parameters)) {
                $value = $parameters[$name];
                unset($parameters[$name]);

                return (string) $value;
            }

            return isset($matches[2]) ? '' : '{'.$name.'}';
        }, $this->uri);

        $uri = rtrim($uri, '/') ?: '/';

        return $parameters ? $uri.'?'.http_build_query($parameters) : $uri;
    }
}
