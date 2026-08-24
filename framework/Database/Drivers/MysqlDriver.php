<?php

namespace Lumia\Database\Drivers;

use PDO;
use PDOException;
use Lumia\Database\QueryException;

/**
 * MySQL 驱动：把查询描述数组编译成带占位符的 SQL。
 */
class MysqlDriver implements DriverInterface
{
    /** @var PDO */
    protected $pdo;

    public function __construct(array $config)
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $config['host'] ?? '127.0.0.1',
            $config['port'] ?? 3306,
            $config['database'] ?? '',
            $config['charset'] ?? 'utf8mb4'
        );

        try {
            $this->pdo = new PDO($dsn, $config['username'] ?? 'root', $config['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            throw new QueryException('数据库连接失败：'.$e->getMessage(), 0, $e);
        }
    }

    public function select(array $query): array
    {
        $columns = $query['columns'] ?? ['*'];
        $columns = $columns === ['*'] ? '*' : implode(', ', array_map([$this, 'wrap'], $columns));

        $sql = 'SELECT '.$columns.' FROM '.$this->wrap($query['table']);
        $bindings = [];

        $sql .= $this->compileWheres($query['wheres'] ?? [], $bindings);
        $sql .= $this->compileOrders($query['orders'] ?? []);
        $sql .= $this->compileLimit($query['limit'] ?? null, $query['offset'] ?? 0);

        return $this->run($sql, $bindings)->fetchAll();
    }

    public function insert(string $table, array $data)
    {
        $columns = implode(', ', array_map([$this, 'wrap'], array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));

        $sql = 'INSERT INTO '.$this->wrap($table)." ({$columns}) VALUES ({$placeholders})";

        $this->run($sql, array_values($data));

        return $this->pdo->lastInsertId();
    }

    public function update(array $query, array $data): int
    {
        $sets = [];
        $bindings = [];

        foreach ($data as $column => $value) {
            $sets[] = $this->wrap($column).' = ?';
            $bindings[] = $value;
        }

        $sql = 'UPDATE '.$this->wrap($query['table']).' SET '.implode(', ', $sets);
        $sql .= $this->compileWheres($query['wheres'] ?? [], $bindings);

        return $this->run($sql, $bindings)->rowCount();
    }

    public function delete(array $query): int
    {
        $bindings = [];
        $sql = 'DELETE FROM '.$this->wrap($query['table']);
        $sql .= $this->compileWheres($query['wheres'] ?? [], $bindings);

        return $this->run($sql, $bindings)->rowCount();
    }

    public function count(array $query): int
    {
        $bindings = [];
        $sql = 'SELECT COUNT(*) AS aggregate FROM '.$this->wrap($query['table']);
        $sql .= $this->compileWheres($query['wheres'] ?? [], $bindings);

        $row = $this->run($sql, $bindings)->fetch();

        return (int) ($row['aggregate'] ?? 0);
    }

    public function ensureTable(string $table, array $columns): void
    {
        if (empty($columns)) {
            return;
        }

        $definitions = ['`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY'];

        foreach ($columns as $name => $definition) {
            if ($name === 'id') {
                continue;
            }

            $definitions[] = $this->wrap($name).' '.$definition;
        }

        $sql = 'CREATE TABLE IF NOT EXISTS '.$this->wrap($table)
            .' ('.implode(', ', $definitions).') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

        $this->pdo->exec($sql);
    }

    /* ------------------------------------------------------------------ */

    protected function compileWheres(array $wheres, array &$bindings): string
    {
        if (empty($wheres)) {
            return '';
        }

        $clauses = [];

        foreach ($wheres as $index => $where) {
            $boolean = $index === 0 ? '' : strtoupper($where['boolean'] ?? 'and').' ';
            $column = $this->wrap($where['column']);

            switch ($where['type'] ?? 'basic') {
                case 'in':
                case 'not_in':
                    if (empty($where['values'])) {
                        // 空集合：IN 恒假，NOT IN 恒真
                        $clauses[] = $boolean.(($where['type'] === 'in') ? '0 = 1' : '1 = 1');
                        break;
                    }

                    $placeholders = implode(', ', array_fill(0, count($where['values']), '?'));
                    $operator = $where['type'] === 'in' ? 'IN' : 'NOT IN';
                    $clauses[] = $boolean."{$column} {$operator} ({$placeholders})";
                    $bindings = array_merge($bindings, array_values($where['values']));
                    break;

                case 'null':
                    $clauses[] = $boolean."{$column} IS NULL";
                    break;

                case 'not_null':
                    $clauses[] = $boolean."{$column} IS NOT NULL";
                    break;

                case 'like':
                    $clauses[] = $boolean."{$column} LIKE ?";
                    $bindings[] = $where['value'];
                    break;

                default:
                    $operator = $this->validateOperator($where['operator']);
                    $clauses[] = $boolean."{$column} {$operator} ?";
                    $bindings[] = $where['value'];
            }
        }

        return ' WHERE '.implode(' ', $clauses);
    }

    protected function compileOrders(array $orders): string
    {
        if (empty($orders)) {
            return '';
        }

        $parts = [];

        foreach ($orders as $order) {
            $direction = strtolower($order['direction']) === 'desc' ? 'DESC' : 'ASC';
            $parts[] = $this->wrap($order['column']).' '.$direction;
        }

        return ' ORDER BY '.implode(', ', $parts);
    }

    protected function compileLimit(?int $limit, int $offset): string
    {
        $sql = '';

        if ($limit !== null) {
            $sql .= ' LIMIT '.(int) $limit;
        }

        if ($offset > 0) {
            // MySQL 要求 OFFSET 必须配合 LIMIT
            $sql .= ($limit === null ? ' LIMIT 18446744073709551615' : '').' OFFSET '.(int) $offset;
        }

        return $sql;
    }

    protected function validateOperator(string $operator): string
    {
        $allowed = ['=', '!=', '<>', '>', '>=', '<', '<=', 'like', 'not like'];

        if (! in_array(strtolower($operator), $allowed, true)) {
            throw new QueryException("不支持的比较运算符 [{$operator}]。");
        }

        return strtoupper($operator);
    }

    /**
     * 标识符加反引号，防注入。
     */
    protected function wrap(string $identifier): string
    {
        if (! preg_match('/^[A-Za-z0-9_.]+$/', $identifier)) {
            throw new QueryException("非法的标识符 [{$identifier}]。");
        }

        return '`'.str_replace('.', '`.`', $identifier).'`';
    }

    protected function run(string $sql, array $bindings): \PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($bindings);

            return $statement;
        } catch (PDOException $e) {
            throw new QueryException("SQL 执行失败 [{$sql}]：".$e->getMessage(), 0, $e);
        }
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }
}
