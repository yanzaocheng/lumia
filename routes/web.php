<?php

/**
 * Web 路由。
 *
 * @var Lumia\Routing\Router $router
 */

use App\Http\Controllers\AuthController;

/** @var Lumia\Routing\Router $router */
$router = app('router');

$router->get('/', function () {
    return redirect(auth()->check() ? '/home' : '/login');
});

// 未登录才能访问
$router->group(['middleware' => 'guest'], function ($router) {
    $router->get('/login', [AuthController::class, 'showLogin'])->name('login');
    $router->get('/register', [AuthController::class, 'showRegister'])->name('register');
});

// 需要登录
$router->group(['middleware' => 'auth'], function ($router) {
    $router->get('/home', [AuthController::class, 'home'])->name('home');
});

$router->post('/logout', [AuthController::class, 'logout'])
    ->middleware('csrf')
    ->name('logout');
