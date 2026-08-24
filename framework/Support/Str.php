<?php

namespace Lumia\Support;

class Str
{
    public static function startsWith(string $haystack, string $needle): bool
    {
        return $needle !== '' && strncmp($haystack, $needle, strlen($needle)) === 0;
    }

    public static function endsWith(string $haystack, string $needle): bool
    {
        return $needle !== '' && substr($haystack, -strlen($needle)) === $needle;
    }

    public static function contains(string $haystack, string $needle): bool
    {
        return $needle !== '' && strpos($haystack, $needle) !== false;
    }

    public static function studly(string $value): string
    {
        return str_replace(' ', '', ucwords(str_replace(['-', '_'], ' ', $value)));
    }

    public static function camel(string $value): string
    {
        return lcfirst(static::studly($value));
    }

    public static function snake(string $value, string $delimiter = '_'): string
    {
        if (ctype_lower($value)) {
            return $value;
        }

        $value = preg_replace('/\s+/u', '', ucwords($value));

        return strtolower(preg_replace('/(.)(?=[A-Z])/u', '$1'.$delimiter, $value));
    }

    /**
     * 复数形式（覆盖常见英文规则，够 ORM 推断表名用）。
     */
    public static function plural(string $value): string
    {
        $irregular = [
            'person' => 'people', 'man' => 'men', 'woman' => 'women',
            'child' => 'children', 'tooth' => 'teeth', 'foot' => 'feet',
        ];

        $lower = strtolower($value);

        if (isset($irregular[$lower])) {
            return $irregular[$lower];
        }

        if (preg_match('/(s|x|z|ch|sh)$/i', $value)) {
            return $value.'es';
        }

        if (preg_match('/[^aeiou]y$/i', $value)) {
            return substr($value, 0, -1).'ies';
        }

        return $value.'s';
    }

    public static function random(int $length = 16): string
    {
        return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
    }

    public static function limit(string $value, int $limit = 100, string $end = '...'): string
    {
        if (mb_strlen($value, 'UTF-8') <= $limit) {
            return $value;
        }

        return rtrim(mb_substr($value, 0, $limit, 'UTF-8')).$end;
    }

    public static function slug(string $title, string $separator = '-'): string
    {
        $title = preg_replace('/[^\p{L}\p{N}]+/u', $separator, $title);

        return trim(strtolower($title), $separator);
    }

    public static function mask(string $value, string $mask = '*', int $keepStart = 3, int $keepEnd = 2): string
    {
        $length = mb_strlen($value, 'UTF-8');

        if ($length <= $keepStart + $keepEnd) {
            return str_repeat($mask, $length);
        }

        return mb_substr($value, 0, $keepStart, 'UTF-8')
            .str_repeat($mask, $length - $keepStart - $keepEnd)
            .mb_substr($value, -$keepEnd, null, 'UTF-8');
    }
}
