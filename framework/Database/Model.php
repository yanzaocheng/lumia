<?php

namespace Lumia\Database;

use JsonSerializable;
use Lumia\Support\Str;

/**
 * 模型基类（Eloquent 风格）。
 *
 * 用法：
 *   User::where('email', $email)->first();
 *   User::create(['name' => 'Tom']);
 *   $user->name = 'Jerry'; $user->save();
 *
 * @method static QueryBuilder where($column, $operator = null, $value = null)
 * @method static QueryBuilder orderBy(string $column, string $direction = 'asc')
 * @method static QueryBuilder limit(int $limit)
 * @method static array get()
 */
abstract class Model implements JsonSerializable
{
    /** @var string 表名，为空时由类名推断 */
    protected $table = '';

    /** @var string */
    protected $primaryKey = 'id';

    /** @var string[] 可批量赋值字段 */
    protected $fillable = [];

    /** @var string[] 序列化时隐藏的字段 */
    protected $hidden = [];

    /** @var array<string, string> 字段类型转换 */
    protected $casts = [];

    /** @var bool 是否自动维护 created_at / updated_at */
    public $timestamps = true;

    /** @var array 当前属性 */
    protected $attributes = [];

    /** @var array 从数据库读出时的原始属性 */
    protected $original = [];

    /** @var bool 是否已存在于数据库 */
    protected $exists = false;

    /** @var array<string, array> 建表结构定义（供 MySQL 驱动使用） */
    protected static $schema = [];

    public function __construct(array $attributes = [])
    {
        $this->fill($attributes);
    }

    /* ------------------------------------------------------------------ */
    /* 属性                                                                */
    /* ------------------------------------------------------------------ */

    /**
     * 批量赋值（仅 fillable 白名单内的字段）。
     */
    public function fill(array $attributes): self
    {
        foreach ($attributes as $key => $value) {
            if ($this->isFillable($key)) {
                $this->setAttribute($key, $value);
            }
        }

        return $this;
    }

    /**
     * 强制赋值，绕过 fillable（框架内部使用）。
     */
    public function forceFill(array $attributes): self
    {
        foreach ($attributes as $key => $value) {
            $this->setAttribute($key, $value);
        }

        return $this;
    }

    protected function isFillable(string $key): bool
    {
        return empty($this->fillable) || in_array($key, $this->fillable, true);
    }

    /**
     * @param  mixed  $value
     */
    public function setAttribute(string $key, $value): void
    {
        // 支持 setXxxAttribute 修改器
        $mutator = 'set'.Str::studly($key).'Attribute';

        if (method_exists($this, $mutator)) {
            $this->{$mutator}($value);

            return;
        }

        $this->attributes[$key] = $value;
    }

    /**
     * @return mixed
     */
    public function getAttribute(string $key)
    {
        $value = $this->attributes[$key] ?? null;

        if (isset($this->casts[$key])) {
            $value = $this->castAttribute($key, $value);
        }

        // 支持 getXxxAttribute 访问器
        $accessor = 'get'.Str::studly($key).'Attribute';

        if (method_exists($this, $accessor)) {
            return $this->{$accessor}($value);
        }

        return $value;
    }

    /**
     * @param  mixed  $value
     * @return mixed
     */
    protected function castAttribute(string $key, $value)
    {
        if ($value === null) {
            return null;
        }

        switch ($this->casts[$key]) {
            case 'int':
            case 'integer':
                return (int) $value;
            case 'float':
            case 'double':
                return (float) $value;
            case 'bool':
            case 'boolean':
                return (bool) $value;
            case 'string':
                return (string) $value;
            case 'array':
            case 'json':
                return is_array($value) ? $value : (json_decode((string) $value, true) ?: []);
            case 'datetime':
                return $value;
        }

        return $value;
    }

    public function getKey()
    {
        return $this->attributes[$this->primaryKey] ?? null;
    }

    public function __get(string $key)
    {
        return $this->getAttribute($key);
    }

    public function __set(string $key, $value): void
    {
        $this->setAttribute($key, $value);
    }

    public function __isset(string $key): bool
    {
        return isset($this->attributes[$key]);
    }

    public function __unset(string $key): void
    {
        unset($this->attributes[$key]);
    }

    /* ------------------------------------------------------------------ */
    /* 查询                                                                */
    /* ------------------------------------------------------------------ */

    public function getTable(): string
    {
        if ($this->table !== '') {
            return $this->table;
        }

        $class = (new \ReflectionClass($this))->getShortName();

        return Str::plural(Str::snake($class));
    }

    public function newQuery(): QueryBuilder
    {
        return Connection::getInstance()
            ->table($this->getTable())
            ->setModel(static::class);
    }

    public static function query(): QueryBuilder
    {
        return (new static())->newQuery();
    }

    /**
     * 由数据库记录构建模型实例。
     */
    public static function hydrate(array $attributes): self
    {
        $model = new static();
        $model->attributes = $attributes;
        $model->original = $attributes;
        $model->exists = true;

        return $model;
    }

    /**
     * 创建并保存一条记录。
     */
    public static function create(array $attributes): self
    {
        $model = new static($attributes);
        $model->save();

        return $model;
    }

    /**
     * @param  int|string  $id
     * @return static|null
     */
    public static function find($id): ?self
    {
        return static::query()->find($id);
    }

    /**
     * @return static[]
     */
    public static function all(): array
    {
        return static::query()->get();
    }

    /**
     * 静态调用转发到查询构造器：User::where(...)
     *
     * @return mixed
     */
    public static function __callStatic(string $method, array $arguments)
    {
        return static::query()->{$method}(...$arguments);
    }

    /**
     * 实例调用转发到查询构造器。
     *
     * @return mixed
     */
    public function __call(string $method, array $arguments)
    {
        return $this->newQuery()->{$method}(...$arguments);
    }

    /* ------------------------------------------------------------------ */
    /* 持久化                                                              */
    /* ------------------------------------------------------------------ */

    public function save(): bool
    {
        $now = date('Y-m-d H:i:s');

        if ($this->timestamps) {
            $this->attributes['updated_at'] = $now;

            if (! $this->exists) {
                $this->attributes['created_at'] = $now;
            }
        }

        if ($this->exists) {
            $dirty = $this->getDirty();

            if (empty($dirty)) {
                return true;
            }

            Connection::getInstance()
                ->table($this->getTable())
                ->where($this->primaryKey, '=', $this->getKey())
                ->update($dirty);
        } else {
            $id = Connection::getInstance()
                ->table($this->getTable())
                ->insert($this->attributes);

            $this->attributes[$this->primaryKey] = is_numeric($id) ? (int) $id : $id;
            $this->exists = true;
        }

        $this->original = $this->attributes;

        return true;
    }

    public function update(array $attributes): bool
    {
        $this->fill($attributes);

        return $this->save();
    }

    public function delete(): bool
    {
        if (! $this->exists) {
            return false;
        }

        Connection::getInstance()
            ->table($this->getTable())
            ->where($this->primaryKey, '=', $this->getKey())
            ->delete();

        $this->exists = false;

        return true;
    }

    /**
     * 相比读取时发生变化的字段。
     */
    public function getDirty(): array
    {
        $dirty = [];

        foreach ($this->attributes as $key => $value) {
            if (! array_key_exists($key, $this->original) || $this->original[$key] !== $value) {
                $dirty[$key] = $value;
            }
        }

        return $dirty;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    /* ------------------------------------------------------------------ */
    /* 序列化                                                              */
    /* ------------------------------------------------------------------ */

    public function toArray(): array
    {
        $result = [];

        foreach ($this->attributes as $key => $value) {
            if (in_array($key, $this->hidden, true)) {
                continue;
            }

            $result[$key] = $this->getAttribute($key);
        }

        return $result;
    }

    #[\ReturnTypeWillChange]
    public function jsonSerialize()
    {
        return $this->toArray();
    }

    public function toJson(int $options = JSON_UNESCAPED_UNICODE): string
    {
        return json_encode($this->toArray(), $options);
    }

    /**
     * 确保表存在（依据子类的 $schema）。
     */
    public static function migrate(): void
    {
        $model = new static();

        Connection::getInstance()->ensureTable($model->getTable(), static::$schema);
    }
}
