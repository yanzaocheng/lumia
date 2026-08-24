<?php

namespace Lumia\Validation;

use Lumia\Database\Connection;
use Lumia\Support\Arr;

/**
 * 验证器。
 *
 * 用法：
 *   Validator::make($data, [
 *       'email' => 'required|email|unique:users,email',
 *       'password' => 'required|min:6|confirmed',
 *   ])->validate();
 */
class Validator
{
    /** @var array */
    protected $data;

    /** @var array<string, string|array> */
    protected $rules;

    /** @var array<string, string> 自定义错误消息，键为 "field.rule" 或 "rule" */
    protected $messages;

    /** @var array<string, string> 字段显示名 */
    protected $attributes;

    /** @var array<string, string[]> */
    protected $errors = [];

    /** @var array<string, string> 默认中文提示 */
    protected static $defaultMessages = [
        'required' => ':attribute 不能为空。',
        'email' => ':attribute 必须是有效的邮箱地址。',
        'min' => ':attribute 长度不能少于 :min 个字符。',
        'max' => ':attribute 长度不能超过 :max 个字符。',
        'between' => ':attribute 长度必须在 :min 到 :max 个字符之间。',
        'confirmed' => ':attribute 两次输入不一致。',
        'unique' => ':attribute 已被占用。',
        'exists' => ':attribute 不存在。',
        'numeric' => ':attribute 必须是数字。',
        'integer' => ':attribute 必须是整数。',
        'string' => ':attribute 必须是字符串。',
        'alpha_dash' => ':attribute 只能包含字母、数字、下划线和短横线。',
        'alpha_num' => ':attribute 只能包含字母和数字。',
        'same' => ':attribute 必须与 :other 一致。',
        'different' => ':attribute 不能与 :other 相同。',
        'in' => ':attribute 的取值不在允许范围内。',
        'regex' => ':attribute 格式不正确。',
        'accepted' => '请先同意 :attribute。',
        'url' => ':attribute 必须是有效的网址。',
        'mobile' => ':attribute 必须是有效的手机号。',
    ];

    public function __construct(array $data, array $rules, array $messages = [], array $attributes = [])
    {
        $this->data = $data;
        $this->rules = $rules;
        $this->messages = $messages;
        $this->attributes = $attributes;
    }

    public static function make(array $data, array $rules, array $messages = [], array $attributes = []): self
    {
        return new static($data, $rules, $messages, $attributes);
    }

    /**
     * 执行验证，失败抛出 ValidationException。
     *
     * @return array 通过验证的数据
     */
    public function validate(): array
    {
        if ($this->fails()) {
            throw new ValidationException($this);
        }

        return $this->validated();
    }

    public function passes(): bool
    {
        $this->errors = [];

        foreach ($this->rules as $field => $rules) {
            $rules = is_string($rules) ? explode('|', $rules) : $rules;
            $value = Arr::get($this->data, $field);

            // 非必填且为空时跳过其余规则
            if (! $this->hasRule($rules, 'required') && $this->isEmpty($value)) {
                continue;
            }

            foreach ($rules as $rule) {
                if ($rule === '') {
                    continue;
                }

                [$name, $parameters] = $this->parseRule($rule);
                $method = 'validate'.str_replace(' ', '', ucwords(str_replace('_', ' ', $name)));

                if (! method_exists($this, $method)) {
                    throw new \InvalidArgumentException("未知的验证规则 [{$name}]。");
                }

                if (! $this->{$method}($field, $value, $parameters)) {
                    $this->addError($field, $name, $parameters);

                    // 同一字段命中一条规则后即停止，提示更清爽
                    break;
                }
            }
        }

        return empty($this->errors);
    }

    public function fails(): bool
    {
        return ! $this->passes();
    }

    /**
     * @return array<string, string[]>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * 每个字段仅取第一条错误，便于前端展示。
     *
     * @return array<string, string>
     */
    public function firstErrors(): array
    {
        return array_map(function ($messages) {
            return $messages[0];
        }, $this->errors);
    }

    /**
     * 仅返回被验证过的字段。
     */
    public function validated(): array
    {
        return Arr::only($this->data, array_keys($this->rules));
    }

    /* ------------------------------------------------------------------ */
    /* 规则实现                                                            */
    /* ------------------------------------------------------------------ */

    protected function validateRequired(string $field, $value, array $parameters): bool
    {
        return ! $this->isEmpty($value);
    }

    protected function validateEmail(string $field, $value, array $parameters): bool
    {
        return (bool) filter_var($value, FILTER_VALIDATE_EMAIL);
    }

    protected function validateUrl(string $field, $value, array $parameters): bool
    {
        return (bool) filter_var($value, FILTER_VALIDATE_URL);
    }

    protected function validateMin(string $field, $value, array $parameters): bool
    {
        return $this->size($value) >= (float) $parameters[0];
    }

    protected function validateMax(string $field, $value, array $parameters): bool
    {
        return $this->size($value) <= (float) $parameters[0];
    }

    protected function validateBetween(string $field, $value, array $parameters): bool
    {
        $size = $this->size($value);

        return $size >= (float) $parameters[0] && $size <= (float) $parameters[1];
    }

    protected function validateConfirmed(string $field, $value, array $parameters): bool
    {
        return $value === Arr::get($this->data, $field.'_confirmation');
    }

    protected function validateSame(string $field, $value, array $parameters): bool
    {
        return $value === Arr::get($this->data, $parameters[0]);
    }

    protected function validateDifferent(string $field, $value, array $parameters): bool
    {
        return $value !== Arr::get($this->data, $parameters[0]);
    }

    protected function validateNumeric(string $field, $value, array $parameters): bool
    {
        return is_numeric($value);
    }

    protected function validateInteger(string $field, $value, array $parameters): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT) !== false;
    }

    protected function validateString(string $field, $value, array $parameters): bool
    {
        return is_string($value);
    }

    protected function validateAlphaDash(string $field, $value, array $parameters): bool
    {
        return (bool) preg_match('/^[\p{L}\p{N}_-]+$/u', (string) $value);
    }

    protected function validateAlphaNum(string $field, $value, array $parameters): bool
    {
        return (bool) preg_match('/^[\p{L}\p{N}]+$/u', (string) $value);
    }

    protected function validateIn(string $field, $value, array $parameters): bool
    {
        return in_array((string) $value, $parameters, true);
    }

    protected function validateRegex(string $field, $value, array $parameters): bool
    {
        return (bool) preg_match($parameters[0], (string) $value);
    }

    protected function validateAccepted(string $field, $value, array $parameters): bool
    {
        return in_array($value, [true, 'true', 1, '1', 'on', 'yes'], true);
    }

    protected function validateMobile(string $field, $value, array $parameters): bool
    {
        return (bool) preg_match('/^1[3-9]\d{9}$/', (string) $value);
    }

    /**
     * unique:表名,字段名,忽略的ID
     */
    protected function validateUnique(string $field, $value, array $parameters): bool
    {
        $table = $parameters[0];
        $column = $parameters[1] ?? $field;

        $query = Connection::getInstance()->table($table)->where($column, '=', $value);

        if (isset($parameters[2])) {
            $query->where('id', '!=', $parameters[2]);
        }

        return ! $query->exists();
    }

    /**
     * exists:表名,字段名
     */
    protected function validateExists(string $field, $value, array $parameters): bool
    {
        $table = $parameters[0];
        $column = $parameters[1] ?? $field;

        return Connection::getInstance()->table($table)->where($column, '=', $value)->exists();
    }

    /* ------------------------------------------------------------------ */
    /* 辅助                                                                */
    /* ------------------------------------------------------------------ */

    protected function parseRule(string $rule): array
    {
        if (strpos($rule, ':') === false) {
            return [$rule, []];
        }

        [$name, $parameters] = explode(':', $rule, 2);

        // regex 规则的正则里可能含逗号，不做拆分
        if ($name === 'regex') {
            return [$name, [$parameters]];
        }

        return [$name, explode(',', $parameters)];
    }

    protected function hasRule(array $rules, string $target): bool
    {
        foreach ($rules as $rule) {
            if ($this->parseRule($rule)[0] === $target) {
                return true;
            }
        }

        return false;
    }

    protected function isEmpty($value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /**
     * @return float 字符串按长度、数字按值计算
     */
    protected function size($value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (is_array($value)) {
            return (float) count($value);
        }

        return (float) mb_strlen((string) $value, 'UTF-8');
    }

    protected function addError(string $field, string $rule, array $parameters): void
    {
        $message = $this->messages[$field.'.'.$rule]
            ?? $this->messages[$field]
            ?? static::$defaultMessages[$rule]
            ?? ':attribute 验证失败。';

        $replacements = [
            ':attribute' => $this->attributes[$field] ?? $field,
            ':min' => $parameters[0] ?? '',
            ':max' => $parameters[1] ?? $parameters[0] ?? '',
            ':other' => $this->attributes[$parameters[0] ?? ''] ?? ($parameters[0] ?? ''),
            ':values' => implode('、', $parameters),
        ];

        $this->errors[$field][] = strtr($message, $replacements);
    }
}
