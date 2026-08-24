<?php

namespace Lumia\Container;

use Closure;
use ReflectionClass;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionMethod;

/**
 * 服务容器：负责类的绑定、解析与依赖自动注入。
 */
class Container
{
    /** @var static|null 全局容器实例 */
    protected static $instance;

    /** @var array<string, array{concrete: mixed, shared: bool}> */
    protected $bindings = [];

    /** @var array<string, mixed> 已解析的单例 */
    protected $instances = [];

    /** @var array<string, string> 接口别名 */
    protected $aliases = [];

    /** @var string[] 正在解析的类，用于检测循环依赖 */
    protected $buildStack = [];

    public static function getInstance(): self
    {
        if (static::$instance === null) {
            static::$instance = new static();
        }

        return static::$instance;
    }

    public static function setInstance(self $container): void
    {
        static::$instance = $container;
    }

    /**
     * 绑定一个类型到容器。
     *
     * @param  Closure|string|null  $concrete
     */
    public function bind(string $abstract, $concrete = null, bool $shared = false): void
    {
        unset($this->instances[$abstract]);

        $this->bindings[$abstract] = [
            'concrete' => $concrete ?? $abstract,
            'shared' => $shared,
        ];
    }

    /**
     * 绑定单例。
     *
     * @param  Closure|string|null  $concrete
     */
    public function singleton(string $abstract, $concrete = null): void
    {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * 直接注册一个已存在的对象。
     *
     * @param  mixed  $instance
     * @return mixed
     */
    public function instance(string $abstract, $instance)
    {
        $this->instances[$abstract] = $instance;

        return $instance;
    }

    public function alias(string $abstract, string $alias): void
    {
        $this->aliases[$alias] = $abstract;
    }

    public function bound(string $abstract): bool
    {
        $abstract = $this->aliases[$abstract] ?? $abstract;

        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]);
    }

    /**
     * 从容器解析出一个实例。
     *
     * @return mixed
     */
    public function make(string $abstract, array $parameters = [])
    {
        $abstract = $this->aliases[$abstract] ?? $abstract;

        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        $binding = $this->bindings[$abstract] ?? null;
        $concrete = $binding['concrete'] ?? $abstract;

        if ($concrete instanceof Closure) {
            $object = $concrete($this, $parameters);
        } elseif ($concrete === $abstract) {
            $object = $this->build($concrete, $parameters);
        } else {
            $object = $this->make($concrete, $parameters);
        }

        if ($binding !== null && $binding['shared']) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    /**
     * 通过反射实例化类并注入构造函数依赖。
     *
     * @return mixed
     */
    protected function build(string $concrete, array $parameters = [])
    {
        if (! class_exists($concrete)) {
            throw new ContainerException("目标类 [{$concrete}] 不存在。");
        }

        if (in_array($concrete, $this->buildStack, true)) {
            throw new ContainerException(
                '检测到循环依赖：'.implode(' -> ', $this->buildStack)." -> {$concrete}"
            );
        }

        $reflector = new ReflectionClass($concrete);

        if (! $reflector->isInstantiable()) {
            throw new ContainerException("目标类 [{$concrete}] 无法实例化。");
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return new $concrete();
        }

        $this->buildStack[] = $concrete;

        try {
            $arguments = $this->resolveDependencies($constructor->getParameters(), $parameters);
        } finally {
            array_pop($this->buildStack);
        }

        return $reflector->newInstanceArgs($arguments);
    }

    /**
     * 调用一个可调用对象并注入其依赖。
     *
     * @param  callable|array|string  $callback
     * @return mixed
     */
    public function call($callback, array $parameters = [])
    {
        if (is_string($callback) && strpos($callback, '@') !== false) {
            $callback = explode('@', $callback, 2);
        }

        if (is_array($callback)) {
            [$target, $method] = $callback;

            if (is_string($target)) {
                $target = $this->make($target);
            }

            $reflector = new ReflectionMethod($target, $method);
            $arguments = $this->resolveDependencies($reflector->getParameters(), $parameters);

            return $reflector->invokeArgs($target, $arguments);
        }

        $reflector = new ReflectionFunction($callback);
        $arguments = $this->resolveDependencies($reflector->getParameters(), $parameters);

        return $reflector->invokeArgs($arguments);
    }

    /**
     * 解析函数/方法的参数列表。
     *
     * @param  \ReflectionParameter[]  $dependencies
     */
    protected function resolveDependencies(array $dependencies, array $parameters): array
    {
        $results = [];

        foreach ($dependencies as $dependency) {
            $name = $dependency->getName();

            // 1. 调用方显式传入的参数（支持名字匹配和位置匹配）
            if (array_key_exists($name, $parameters)) {
                $results[] = $parameters[$name];
                continue;
            }

            $type = $dependency->getType();

            // 2. 类型提示为类：递归解析
            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                $results[] = $this->make($type->getName());
                continue;
            }

            // 3. 有默认值
            if ($dependency->isDefaultValueAvailable()) {
                $results[] = $dependency->getDefaultValue();
                continue;
            }

            if ($type instanceof ReflectionNamedType && $type->allowsNull()) {
                $results[] = null;
                continue;
            }

            throw new ContainerException("无法解析依赖参数 \${$name}。");
        }

        return $results;
    }
}
