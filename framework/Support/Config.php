<?php

namespace Lumia\Support;

/**
 * 配置仓库，读取 config/*.php 并支持 "app.name" 点语法。
 */
class Config
{
    /** @var array */
    protected $items = [];

    public function __construct(array $items = [])
    {
        $this->items = $items;
    }

    /**
     * 加载配置目录下的所有 php 文件，文件名即顶级键。
     */
    public function loadFrom(string $directory): void
    {
        foreach (glob(rtrim($directory, '/\\').'/*.php') ?: [] as $file) {
            $this->items[basename($file, '.php')] = require $file;
        }
    }

    /**
     * @param  mixed  $default
     * @return mixed
     */
    public function get(string $key, $default = null)
    {
        return Arr::get($this->items, $key, $default);
    }

    /**
     * @param  mixed  $value
     */
    public function set(string $key, $value): void
    {
        Arr::set($this->items, $key, $value);
    }

    public function has(string $key): bool
    {
        return Arr::has($this->items, $key);
    }

    public function all(): array
    {
        return $this->items;
    }
}
