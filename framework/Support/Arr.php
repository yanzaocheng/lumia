<?php

namespace Lumia\Support;

/**
 * 数组辅助工具，支持 "a.b.c" 点语法。
 */
class Arr
{
    /**
     * @param  mixed  $default
     * @return mixed
     */
    public static function get(array $array, ?string $key, $default = null)
    {
        if ($key === null) {
            return $array;
        }

        if (array_key_exists($key, $array)) {
            return $array[$key];
        }

        if (strpos($key, '.') === false) {
            return $default;
        }

        $current = $array;

        foreach (explode('.', $key) as $segment) {
            if (is_array($current) && array_key_exists($segment, $current)) {
                $current = $current[$segment];
            } else {
                return $default;
            }
        }

        return $current;
    }

    /**
     * @param  mixed  $value
     */
    public static function set(array &$array, string $key, $value): array
    {
        $keys = explode('.', $key);
        $current = &$array;

        foreach ($keys as $i => $segment) {
            if ($i === count($keys) - 1) {
                break;
            }

            if (! isset($current[$segment]) || ! is_array($current[$segment])) {
                $current[$segment] = [];
            }

            $current = &$current[$segment];
        }

        $current[end($keys)] = $value;

        return $array;
    }

    public static function has(array $array, string $key): bool
    {
        return static::get($array, $key, $sentinel = new \stdClass()) !== $sentinel;
    }

    public static function only(array $array, array $keys): array
    {
        return array_intersect_key($array, array_flip($keys));
    }

    public static function except(array $array, array $keys): array
    {
        return array_diff_key($array, array_flip($keys));
    }

    /**
     * 取第一个满足条件的元素。
     *
     * @return mixed
     */
    public static function first(array $array, ?callable $callback = null, $default = null)
    {
        if ($callback === null) {
            return empty($array) ? $default : reset($array);
        }

        foreach ($array as $key => $value) {
            if ($callback($value, $key)) {
                return $value;
            }
        }

        return $default;
    }

    public static function pluck(array $array, string $column, ?string $key = null): array
    {
        $results = [];

        foreach ($array as $item) {
            $value = is_array($item) ? static::get($item, $column) : $item->{$column};

            if ($key === null) {
                $results[] = $value;
            } else {
                $results[is_array($item) ? static::get($item, $key) : $item->{$key}] = $value;
            }
        }

        return $results;
    }

    /**
     * 判断是否为“列表”（连续数字键）。
     */
    public static function isList(array $array): bool
    {
        return $array === [] || array_keys($array) === range(0, count($array) - 1);
    }
}
