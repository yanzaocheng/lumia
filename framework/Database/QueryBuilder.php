<?php

namespace Lumia\Database;

use Lumia\Database\Drivers\DriverInterface;

/**
 * 链式查询构造器。
 */
class QueryBuilder
{
    /** @var DriverInterface */
    protected $driver;

    /** @var string */
    protected $table;

    /** @var array */
    protected $wheres = [];

    /** @var array */
    protected $orders = [];

    /** @var int|null */
    protected $limit;

    /** @var int */
    protected $offset = 0;

    /** @var array */
    protected $columns = ['*'];

    /** @var string|null 结果要水合成的模型类 */
    protected $model;

    public function __construct(DriverInterface $driver, string $table)
    {
        $this->driver = $driver;
        $this->table = $table;
    }

    public function setModel(string $model): self
    {
        $this->model = $model;

        return $this;
    }

    public function select(array $columns): self
    {
        $this->columns = $columns;

        return $this;
    }

    /**
     * where('age', '>', 18) / where('name', 'Tom') / where(['a' => 1, 'b' => 2])
     *
     * @param  string|array  $column
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function where($column, $operator = null, $value = null, string $boolean = 'and'): self
    {
        if (is_array($column)) {
            foreach ($column as $key => $val) {
                $this->where($key, '=', $val, $boolean);
            }

            return $this;
        }

        // 两个参数时视为相等比较
        if (func_num_args() === 2 || ($value === null && ! in_array($operator, ['=', '!=', '<>', '>', '>=', '<', '<='], true))) {
            $value = $operator;
            $operator = '=';
        }

        $this->wheres[] = [
            'type' => 'basic',
            'column' => $column,
            'operator' => $operator,
            'value' => $value,
            'boolean' => $boolean,
        ];

        return $this;
    }

    /**
     * @param  mixed  $operator
     * @param  mixed  $value
     */
    public function orWhere(string $column, $operator = null, $value = null): self
    {
        if (func_num_args() === 2) {
            return $this->where($column, '=', $operator, 'or');
        }

        return $this->where($column, $operator, $value, 'or');
    }

    public function whereIn(string $column, array $values, string $boolean = 'and'): self
    {
        $this->wheres[] = [
            'type' => 'in',
            'column' => $column,
            'values' => $values,
            'boolean' => $boolean,
        ];

        return $this;
    }

    public function whereNotIn(string $column, array $values, string $boolean = 'and'): self
    {
        $this->wheres[] = [
            'type' => 'not_in',
            'column' => $column,
            'values' => $values,
            'boolean' => $boolean,
        ];

        return $this;
    }

    public function whereNull(string $column, string $boolean = 'and'): self
    {
        $this->wheres[] = ['type' => 'null', 'column' => $column, 'boolean' => $boolean];

        return $this;
    }

    public function whereNotNull(string $column, string $boolean = 'and'): self
    {
        $this->wheres[] = ['type' => 'not_null', 'column' => $column, 'boolean' => $boolean];

        return $this;
    }

    public function whereLike(string $column, string $value, string $boolean = 'and'): self
    {
        $this->wheres[] = ['type' => 'like', 'column' => $column, 'value' => $value, 'boolean' => $boolean];

        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $this->orders[] = ['column' => $column, 'direction' => $direction];

        return $this;
    }

    public function latest(string $column = 'id'): self
    {
        return $this->orderBy($column, 'desc');
    }

    public function limit(int $limit): self
    {
        $this->limit = $limit;

        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offset = $offset;

        return $this;
    }

    /**
     * 分页取数据。
     */
    public function forPage(int $page, int $perPage = 15): self
    {
        return $this->offset(($page - 1) * $perPage)->limit($perPage);
    }

    /**
     * 条件成立时才应用回调（链式条件分支）。
     *
     * @param  mixed  $condition
     */
    public function when($condition, callable $callback): self
    {
        if ($condition) {
            $callback($this, $condition);
        }

        return $this;
    }

    /* ------------------------------------------------------------------ */
    /* 执行                                                                */
    /* ------------------------------------------------------------------ */

    public function toQuery(): array
    {
        return [
            'table' => $this->table,
            'wheres' => $this->wheres,
            'orders' => $this->orders,
            'limit' => $this->limit,
            'offset' => $this->offset,
            'columns' => $this->columns,
        ];
    }

    /**
     * @return array 记录数组或模型数组
     */
    public function get(): array
    {
        $rows = $this->driver->select($this->toQuery());

        if ($this->model === null) {
            return $rows;
        }

        return array_map([$this->model, 'hydrate'], $rows);
    }

    /**
     * @return array|Model|null
     */
    public function first()
    {
        $rows = $this->limit(1)->get();

        return $rows[0] ?? null;
    }

    /**
     * @param  int|string  $id
     * @return array|Model|null
     */
    public function find($id)
    {
        return $this->where('id', '=', $id)->first();
    }

    public function count(): int
    {
        return $this->driver->count($this->toQuery());
    }

    public function exists(): bool
    {
        return $this->count() > 0;
    }

    /**
     * @return int|string 新记录主键
     */
    public function insert(array $data)
    {
        return $this->driver->insert($this->table, $data);
    }

    public function update(array $data): int
    {
        return $this->driver->update($this->toQuery(), $data);
    }

    public function delete(): int
    {
        return $this->driver->delete($this->toQuery());
    }

    /**
     * 取某一列的值列表。
     */
    public function pluck(string $column): array
    {
        return array_column($this->select([$column])->get(), $column);
    }

    /**
     * @return mixed
     */
    public function value(string $column)
    {
        $row = $this->select([$column])->first();

        if ($row === null) {
            return null;
        }

        return is_array($row) ? ($row[$column] ?? null) : $row->{$column};
    }
}
