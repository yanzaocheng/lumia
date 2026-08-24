<?php

namespace App\Models;

use Lumia\Auth\AuthManager;
use Lumia\Database\Model;

/**
 * 用户模型。
 *
 * @property int    $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $created_at
 */
class User extends Model
{
    protected $table = 'users';

    protected $fillable = ['name', 'email', 'password'];

    /** 序列化时永远不暴露密码 */
    protected $hidden = ['password'];

    protected $casts = [
        'id' => 'integer',
    ];

    /** 切换到 MySQL 驱动时用于建表 */
    protected static $schema = [
        'name' => 'VARCHAR(50) NOT NULL',
        'email' => 'VARCHAR(120) NOT NULL UNIQUE',
        'password' => 'VARCHAR(255) NOT NULL',
        'last_login_at' => 'DATETIME NULL',
        'login_count' => 'INT UNSIGNED NOT NULL DEFAULT 0',
        'created_at' => 'DATETIME NULL',
        'updated_at' => 'DATETIME NULL',
    ];

    /**
     * 赋值时自动哈希，杜绝明文密码入库。
     */
    public function setPasswordAttribute(string $value): void
    {
        // 已经是 bcrypt 哈希就不再二次加密
        $this->attributes['password'] = password_get_info($value)['algo']
            ? $value
            : AuthManager::hash($value);
    }

    /**
     * 邮箱统一小写存储。
     */
    public function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = strtolower(trim($value));
    }

    /**
     * 昵称首字，用作头像。
     */
    public function getInitialAttribute(): string
    {
        return mb_substr((string) ($this->attributes['name'] ?? '?'), 0, 1, 'UTF-8');
    }

    public static function findByEmail(string $email): ?self
    {
        return static::query()->where('email', '=', strtolower(trim($email)))->first();
    }

    /**
     * 记录一次登录。
     */
    public function recordLogin(): void
    {
        $this->attributes['last_login_at'] = date('Y-m-d H:i:s');
        $this->attributes['login_count'] = (int) ($this->attributes['login_count'] ?? 0) + 1;

        $this->save();
    }

    /**
     * 给前端用的安全字段集合。
     */
    public function toArray(): array
    {
        $data = parent::toArray();

        $data['initial'] = $this->initial;

        return $data;
    }
}
