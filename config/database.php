<?php

return [
    /*
     * 默认驱动：
     *   json  —— 基于文件的存储，零依赖，开箱即用
     *   mysql —— 需要 pdo_mysql 扩展与可用的数据库
     */
    'default' => 'json',

    'connections' => [
        'json' => [
            'path' => __DIR__.'/../storage/database',
        ],

        'mysql' => [
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => 'lumia',
            'username' => 'root',
            'password' => '',
            'charset' => 'utf8mb4',
        ],
    ],
];
