<?php

/**
 * PSR-4 自动加载（不依赖 Composer）。
 */

$basePath = dirname(__DIR__);

spl_autoload_register(function (string $class) use ($basePath) {
    static $prefixes = [
        'Lumia\\' => 'framework',
        'App\\' => 'app',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
            continue;
        }

        $relative = substr($class, strlen($prefix));
        $path = $basePath.DIRECTORY_SEPARATOR.$directory.DIRECTORY_SEPARATOR
            .str_replace('\\', DIRECTORY_SEPARATOR, $relative).'.php';

        if (file_exists($path)) {
            require $path;

            return;
        }
    }
});

require $basePath.DIRECTORY_SEPARATOR.'framework'.DIRECTORY_SEPARATOR.'Support'.DIRECTORY_SEPARATOR.'helpers.php';

return new Lumia\Foundation\Application($basePath);
