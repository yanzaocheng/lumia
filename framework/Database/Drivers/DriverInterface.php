<?php

namespace Lumia\Database\Drivers;

/**
 * 存储驱动接口。
 *
 * 查询以数组形式描述（table / wheres / orders / limit / offset / columns），
 * 由各驱动自行翻译成 SQL 或内存操作。
 */
interface DriverInterface
{
    public function select(array $query): array;

    /**
     * @return int|string 新记录主键
     */
    public function insert(string $table, array $data);

    public function update(array $query, array $data): int;

    public function delete(array $query): int;

    public function count(array $query): int;

    /**
     * 建表（JSON 驱动为创建文件，MySQL 驱动执行 DDL）。
     */
    public function ensureTable(string $table, array $columns): void;
}
