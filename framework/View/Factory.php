<?php

namespace Lumia\View;

/**
 * 视图工厂：查找模板、编译缓存、处理继承与片段。
 */
class Factory
{
    const PARENT_PLACEHOLDER = '##__lumia_parent__##';

    /** @var string 模板根目录 */
    protected $path;

    /** @var string 编译缓存目录 */
    protected $cachePath;

    /** @var Compiler */
    protected $compiler;

    /** @var array 所有视图共享的数据 */
    protected $shared = [];

    /** @var array<string, string> 已渲染的片段 */
    protected $sections = [];

    /** @var string[] 片段名栈 */
    protected $sectionStack = [];

    /** @var array<string, string[]> 堆栈内容（@push/@stack） */
    protected $stacks = [];

    /** @var string[] */
    protected $pushStack = [];

    /** @var string[] 当前渲染层要继承的父模板 */
    protected $extendStack = [];

    /** @var bool 是否强制重新编译 */
    protected $debug;

    public function __construct(string $path, string $cachePath, bool $debug = false)
    {
        $this->path = rtrim($path, '/\\');
        $this->cachePath = rtrim($cachePath, '/\\');
        $this->compiler = new Compiler();
        $this->debug = $debug;

        if (! is_dir($this->cachePath)) {
            mkdir($this->cachePath, 0777, true);
        }
    }

    public function make(string $view, array $data = []): View
    {
        return new View($this, $view, array_merge($this->shared, $data));
    }

    public function exists(string $view): bool
    {
        return file_exists($this->resolvePath($view));
    }

    /**
     * 共享数据给所有视图。
     *
     * @param  mixed  $value
     */
    public function share(string $key, $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * "auth.login" => resources/views/auth/login.blade.php
     */
    public function resolvePath(string $view): string
    {
        $relative = str_replace('.', DIRECTORY_SEPARATOR, $view);

        foreach (['.blade.php', '.php'] as $extension) {
            $path = $this->path.DIRECTORY_SEPARATOR.$relative.$extension;

            if (file_exists($path)) {
                return $path;
            }
        }

        return $this->path.DIRECTORY_SEPARATOR.$relative.'.blade.php';
    }

    /**
     * 渲染视图（含继承链）。
     */
    public function render(string $view, array $data = []): string
    {
        $path = $this->resolvePath($view);

        if (! file_exists($path)) {
            throw new ViewNotFoundException("视图 [{$view}] 不存在：{$path}");
        }

        $this->extendStack[] = null;

        $content = $this->evaluate($this->compiled($path), $data);

        $parent = array_pop($this->extendStack);

        if ($parent !== null) {
            // 子模板的输出已经存进 sections，这里改渲染父模板
            return $this->render($parent, $data);
        }

        return $content;
    }

    /**
     * 取编译后的文件路径，必要时重新编译。
     */
    protected function compiled(string $path): string
    {
        $compiledPath = $this->cachePath.DIRECTORY_SEPARATOR.md5($path).'.php';

        $expired = ! file_exists($compiledPath)
            || filemtime($path) > filemtime($compiledPath);

        if ($this->debug || $expired) {
            file_put_contents(
                $compiledPath,
                "<?php /* 由 Lumia 模板引擎编译自 {$path} */ ?>\n".$this->compiler->compile(file_get_contents($path))
            );
        }

        return $compiledPath;
    }

    /**
     * 在隔离作用域中执行编译后的模板。
     */
    protected function evaluate(string $compiledPath, array $data): string
    {
        $__view = $this;

        extract($data, EXTR_SKIP);

        ob_start();

        try {
            include $compiledPath;
        } catch (\Throwable $e) {
            ob_end_clean();

            throw $e;
        }

        return ob_get_clean();
    }

    /* ------------------------------------------------------------------ */
    /* 模板继承                                                            */
    /* ------------------------------------------------------------------ */

    public function extend(string $parent): void
    {
        // 覆盖当前层的父模板标记
        $this->extendStack[count($this->extendStack) - 1] = $parent;
    }

    /**
     * @param  string|null  $content 双参数写法 @section('title', '登录')
     */
    public function startSection(string $name, ?string $content = null): void
    {
        if ($content !== null) {
            $this->putSection($name, $content);

            return;
        }

        $this->sectionStack[] = $name;
        ob_start();
    }

    public function stopSection(): string
    {
        $name = array_pop($this->sectionStack);
        $content = ob_get_clean();

        $this->putSection($name, $content);

        return $name;
    }

    /**
     * @show：结束片段并立即输出。
     */
    public function yieldSection(): string
    {
        $name = $this->stopSection();

        return $this->yieldContent($name);
    }

    /**
     * 写入片段。先渲染的（子模板）优先，父模板的内容用于填充 @parent。
     */
    protected function putSection(string $name, string $content): void
    {
        if (isset($this->sections[$name])) {
            $this->sections[$name] = str_replace(
                static::PARENT_PLACEHOLDER,
                $content,
                $this->sections[$name]
            );

            return;
        }

        $this->sections[$name] = $content;
    }

    public function yieldContent(string $name, string $default = ''): string
    {
        $content = $this->sections[$name] ?? $default;

        return str_replace(static::PARENT_PLACEHOLDER, '', $content);
    }

    public function parentPlaceholder(): string
    {
        return static::PARENT_PLACEHOLDER;
    }

    /* ------------------------------------------------------------------ */
    /* 堆栈                                                                */
    /* ------------------------------------------------------------------ */

    public function startPush(string $name): void
    {
        $this->pushStack[] = $name;
        ob_start();
    }

    public function stopPush(): void
    {
        $name = array_pop($this->pushStack);
        $this->stacks[$name][] = ob_get_clean();
    }

    public function yieldStack(string $name): string
    {
        return implode('', $this->stacks[$name] ?? []);
    }

    /* ------------------------------------------------------------------ */
    /* 局部视图                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * @include('partial') 或 @include('partial', ['k' => 'v'])
     *
     * 单参数写法时第二个参数是调用处的变量表；双参数写法时第三个才是。
     */
    public function renderPartial(string $view, array $first = [], ?array $second = null): string
    {
        if ($second === null) {
            $context = $first;
            $extra = [];
        } else {
            $extra = $first;
            $context = $second;
        }

        // 过滤模板引擎的内部变量
        $context = array_filter($context, function ($key) {
            return strpos($key, '__') !== 0;
        }, ARRAY_FILTER_USE_KEY);

        return $this->render($view, array_merge($context, $extra));
    }
}
