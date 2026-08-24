<?php

namespace Lumia\Database\Drivers;

use Lumia\Database\QueryException;

/**
 * 基于 JSON 文件的存储驱动 —— 零外部依赖，开箱即用。
 *
 * 每张表对应 storage/database/{table}.json：
 *   {"auto_increment": 4, "rows": [{...}, {...}]}
 *
 * 写操作全程持有排他文件锁，避免并发写入互相覆盖。
 */
class JsonDriver implements DriverInterface
{
    /** @var string */
    protected $directory;

    public function __construct(string $directory)
    {
        $this->directory = rtrim($directory, '/\\');

        if (! is_dir($this->directory)) {
            mkdir($this->directory, 0777, true);
        }
    }

    public function select(array $query): array
    {
        $table = $this->read($query['table']);
        $rows = $this->applyWheres($table['rows'], $query['wheres'] ?? []);
        $rows = $this->applyOrders($rows, $query['orders'] ?? []);
        $rows = $this->applyLimit($rows, $query['limit'] ?? null, $query['offset'] ?? 0);

        $columns = $query['columns'] ?? ['*'];

        if ($columns !== ['*']) {
            $rows = array_map(function ($row) use ($columns) {
                return array_intersect_key($row, array_flip($columns));
            }, $rows);
        }

        return array_values($rows);
    }

    public function insert(string $table, array $data)
    {
        return $this->transaction($table, function (array &$content) use ($data) {
            $id = $content['auto_increment'];
            $content['auto_increment']++;

            $row = array_merge(['id' => $id], $data);
            $content['rows'][] = $row;

            return $id;
        });
    }

    public function update(array $query, array $data): int
    {
        return $this->transaction($query['table'], function (array &$content) use ($query, $data) {
            $affected = 0;
            $targets = $this->applyWheres($content['rows'], $query['wheres'] ?? []);
            $ids = array_column($targets, 'id');

            foreach ($content['rows'] as $index => $row) {
                if (in_array($row['id'], $ids, true)) {
                    $content['rows'][$index] = array_merge($row, $data);
                    $affected++;
                }
            }

            return $affected;
        });
    }

    public function delete(array $query): int
    {
        return $this->transaction($query['table'], function (array &$content) use ($query) {
            $targets = $this->applyWheres($content['rows'], $query['wheres'] ?? []);
            $ids = array_column($targets, 'id');

            $content['rows'] = array_values(array_filter($content['rows'], function ($row) use ($ids) {
                return ! in_array($row['id'], $ids, true);
            }));

            return count($ids);
        });
    }

    public function count(array $query): int
    {
        $table = $this->read($query['table']);

        return count($this->applyWheres($table['rows'], $query['wheres'] ?? []));
    }

    public function ensureTable(string $table, array $columns): void
    {
        $path = $this->path($table);

        if (! file_exists($path)) {
            $this->write($path, ['auto_increment' => 1, 'rows' => []]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* 条件过滤                                                            */
    /* ------------------------------------------------------------------ */

    protected function applyWheres(array $rows, array $wheres): array
    {
        if (empty($wheres)) {
            return $rows;
        }

        return array_values(array_filter($rows, function ($row) use ($wheres) {
            $result = null;

            foreach ($wheres as $where) {
                $matched = $this->matchWhere($row, $where);

                if ($result === null) {
                    $result = $matched;
                } elseif (($where['boolean'] ?? 'and') === 'or') {
                    $result = $result || $matched;
                } else {
                    $result = $result && $matched;
                }
            }

            return $result ?? true;
        }));
    }

    protected function matchWhere(array $row, array $where): bool
    {
        $value = $row[$where['column']] ?? null;

        switch ($where['type'] ?? 'basic') {
            case 'in':
                return in_array($value, $where['values'], false);
            case 'not_in':
                return ! in_array($value, $where['values'], false);
            case 'null':
                return $value === null;
            case 'not_null':
                return $value !== null;
            case 'like':
                $pattern = '/^'.str_replace(['%', '_'], ['.*', '.'], preg_quote($where['value'], '/')).'$/iu';

                return (bool) preg_match($pattern, (string) $value);
        }

        $operand = $where['value'];

        switch ($where['operator']) {
            case '=':
                // 字符串比较用严格相等，避免 "0e123" == "0" 之类的意外
                return is_string($value) || is_string($operand)
                    ? (string) $value === (string) $operand
                    : $value == $operand;
            case '!=':
            case '<>':
                return is_string($value) || is_string($operand)
                    ? (string) $value !== (string) $operand
                    : $value != $operand;
            case '>':
                return $value > $operand;
            case '>=':
                return $value >= $operand;
            case '<':
                return $value < $operand;
            case '<=':
                return $value <= $operand;
        }

        throw new QueryException("不支持的比较运算符 [{$where['operator']}]。");
    }

    protected function applyOrders(array $rows, array $orders): array
    {
        if (empty($orders)) {
            return $rows;
        }

        usort($rows, function ($a, $b) use ($orders) {
            foreach ($orders as $order) {
                $left = $a[$order['column']] ?? null;
                $right = $b[$order['column']] ?? null;

                $comparison = is_numeric($left) && is_numeric($right)
                    ? $left <=> $right
                    : strcmp((string) $left, (string) $right);

                if ($comparison !== 0) {
                    return strtolower($order['direction']) === 'desc' ? -$comparison : $comparison;
                }
            }

            return 0;
        });

        return $rows;
    }

    protected function applyLimit(array $rows, ?int $limit, int $offset): array
    {
        if ($offset > 0 || $limit !== null) {
            $rows = array_slice($rows, $offset, $limit);
        }

        return $rows;
    }

    /* ------------------------------------------------------------------ */
    /* 文件读写                                                            */
    /* ------------------------------------------------------------------ */

    protected function path(string $table): string
    {
        if (! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            throw new QueryException("非法的表名 [{$table}]。");
        }

        return $this->directory.DIRECTORY_SEPARATOR.$table.'.json';
    }

    protected function read(string $table): array
    {
        $path = $this->path($table);

        if (! file_exists($path)) {
            return ['auto_increment' => 1, 'rows' => []];
        }

        $content = json_decode((string) file_get_contents($path), true);

        return is_array($content) ? $content : ['auto_increment' => 1, 'rows' => []];
    }

    protected function write(string $path, array $content): void
    {
        file_put_contents(
            $path,
            json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            LOCK_EX
        );
    }

    /**
     * 在排他锁内读取-修改-写回，保证并发安全。
     *
     * @return mixed 回调的返回值
     */
    protected function transaction(string $table, callable $callback)
    {
        $path = $this->path($table);

        if (! file_exists($path)) {
            $this->write($path, ['auto_increment' => 1, 'rows' => []]);
        }

        $handle = fopen($path, 'r+');

        if ($handle === false) {
            throw new QueryException("无法打开数据文件 [{$path}]。");
        }

        try {
            if (! flock($handle, LOCK_EX)) {
                throw new QueryException("无法锁定数据文件 [{$path}]。");
            }

            $raw = stream_get_contents($handle);
            $content = json_decode((string) $raw, true);

            if (! is_array($content)) {
                $content = ['auto_increment' => 1, 'rows' => []];
            }

            $result = $callback($content);

            $json = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $json);
            fflush($handle);

            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
