<?php

return [
    'name' => 'Lumia',

    // 开发期建议开启：显示详细错误、模板不走缓存
    'debug' => true,

    'timezone' => 'Asia/Shanghai',

    // 认证使用的用户模型
    'auth_model' => App\Models\User::class,

    'session' => [
        'cookie' => 'lumia_session',
        'lifetime' => 7200,
        'path' => __DIR__.'/../storage/sessions',
    ],

    // 全局中间件：每个请求都会经过
    'middleware' => [
        Lumia\Http\Middleware\TrimStrings::class,
    ],

    // 中间件别名，路由里用 'auth'、'throttle:5,1' 引用
    'middleware_aliases' => [
        'auth' => Lumia\Http\Middleware\Authenticate::class,
        'guest' => Lumia\Http\Middleware\RedirectIfAuthenticated::class,
        'csrf' => Lumia\Http\Middleware\VerifyCsrfToken::class,
        'throttle' => Lumia\Http\Middleware\ThrottleRequests::class,
    ],

    // 无需 CSRF 校验的路径
    'csrf_except' => [],
];
