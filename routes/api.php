<?php

/**
 * API 路由，自动带 /api 前缀。
 */

use App\Http\Controllers\AuthController;

/** @var Lumia\Routing\Router $router */
$router = app('router');

$router->group(['prefix' => 'auth', 'middleware' => 'csrf'], function ($router) {
    // throttle 放在最前：限流要先于任何业务判断，避免被提前短路
    $router->post('/register', [AuthController::class, 'register'])
        ->middleware(['throttle:10,1', 'guest']);

    $router->post('/login', [AuthController::class, 'login'])
        ->middleware(['throttle:10,1', 'guest']);

    $router->post('/logout', [AuthController::class, 'logout'])
        ->middleware('auth');

    $router->get('/me', [AuthController::class, 'me'])
        ->middleware('auth');

    $router->post('/check-email', [AuthController::class, 'checkEmail'])
        ->middleware('throttle:60,1');
});
