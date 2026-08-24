<?php

/**
 * Lumia 框架的唯一入口。
 *
 * 本地启动：php -S localhost:8000 -t public
 */

// 内置服务器：静态文件直接交给它处理
if (php_sapi_name() === 'cli-server') {
    $file = __DIR__.parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

    if (is_file($file)) {
        return false;
    }
}

/** @var Lumia\Foundation\Application $app */
$app = require dirname(__DIR__).'/bootstrap/autoload.php';

$app->run();
