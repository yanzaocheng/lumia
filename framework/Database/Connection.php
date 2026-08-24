<?php

namespace Lumia\Database;

use Lumia\Database\Drivers\DriverInterface;
use Lumia\Database\Drivers\JsonDriver;
use Lumia\Database\Drivers\MysqlDriver;

/**
 * 数据库连接管理器：按配置创建驱动，并提供 table() 入口。
 */
class Connection
{
    /** @var array */
    protected $config;

    /** @var DriverInterface|null 延迟创建 */
    protected $driver;

    /** @var Connection|null */
    protected static $instance;

    public function __construct(array $config)
    {
        $this->config = $config;
        static::$instance = $this;
    }

    public static function getInstance(): self
    {
        if (static::$instance === null) {
            throw new QueryException('数据库连接尚未初始化。');
        }

        return static::$instance;
    }

    public function driver(): DriverInterface
    {
        if ($this->driver !== null) {
            return $this->driver;
        }

        $name = $this->config['default'] ?? 'json';
        $settings = $this->config['connections'][$name] ?? [];

        switch ($name) {
            case 'json':
                $this->driver = new JsonDriver($settings['path'] ?? sys_get_temp_dir());
                break;
            case 'mysql':
                $this->driver = new MysqlDriver($settings);
                break;
            default:
                throw new QueryException("不支持的数据库驱动 [{$name}]。");
        }

        return $this->driver;
    }

    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this->driver(), $table);
    }

    public function ensureTable(string $table, array $columns = []): void
    {
        $this->driver()->ensureTable($table, $columns);
    }

    public function getDriverName(): string
    {
        return $this->config['default'] ?? 'json';
    }
}
