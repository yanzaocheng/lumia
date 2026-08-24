<?php

namespace App\Http\Controllers;

use App\Models\User;
use Lumia\Auth\AuthManager;
use Lumia\Http\JsonResponse;
use Lumia\Http\Request;
use Lumia\Routing\Controller;
use Lumia\View\View;

/**
 * 注册 / 登录 / 登出。
 *
 * 页面由 PHP 模板渲染骨架，表单交互全部走这里的 JSON 接口。
 */
class AuthController extends Controller
{
    /** @var AuthManager */
    protected $auth;

    /**
     * 依赖由容器自动注入。
     */
    public function __construct(AuthManager $auth)
    {
        $this->auth = $auth;
    }

    /* ------------------------------------------------------------------ */
    /* 页面                                                                */
    /* ------------------------------------------------------------------ */

    public function showLogin(): View
    {
        return $this->view('auth.index', ['mode' => 'login']);
    }

    public function showRegister(): View
    {
        return $this->view('auth.index', ['mode' => 'register']);
    }

    public function home(): View
    {
        return $this->view('home', ['user' => $this->auth->user()]);
    }

    /* ------------------------------------------------------------------ */
    /* 接口                                                                */
    /* ------------------------------------------------------------------ */

    /**
     * 注册。
     */
    public function register(Request $request): JsonResponse
    {
        $data = $this->validate($request, [
            'name' => 'required|string|between:2,20|alpha_dash',
            'email' => 'required|email|max:120|unique:users,email',
            'password' => 'required|string|between:6,32|confirmed',
            'agree' => 'accepted',
        ], [
            'name.alpha_dash' => '昵称只能包含中英文、数字、下划线和短横线。',
        ], [
            'name' => '昵称',
            'email' => '邮箱',
            'password' => '密码',
            'agree' => '用户协议',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            // 模型的修改器会自动做 bcrypt 哈希
            'password' => $data['password'],
        ]);

        $this->auth->login($user);
        $user->recordLogin();

        return $this->success([
            'user' => $user->toArray(),
            'redirect' => '/home',
            // 登录会重新生成会话，旧的 CSRF 令牌随之失效，这里回传新令牌
            'token' => csrf_token(),
        ], '注册成功，正在进入…');
    }

    /**
     * 登录。
     */
    public function login(Request $request): JsonResponse
    {
        $data = $this->validate($request, [
            'email' => 'required|email',
            'password' => 'required|string',
        ], [], [
            'email' => '邮箱',
            'password' => '密码',
        ]);

        $credentials = [
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
        ];

        if (! $this->auth->attempt($credentials, $request->boolean('remember'))) {
            // 不区分“邮箱不存在”和“密码错误”，避免账号枚举
            return $this->error('邮箱或密码不正确。', 422, [
                'password' => ['邮箱或密码不正确。'],
            ]);
        }

        $user = $this->auth->user();
        $user->recordLogin();

        return $this->success([
            'user' => $user->toArray(),
            'redirect' => '/home',
            'token' => csrf_token(),
        ], '登录成功，正在进入…');
    }

    /**
     * 登出。
     */
    public function logout(Request $request)
    {
        $this->auth->logout();

        if ($request->wantsJson()) {
            return $this->success(['redirect' => '/login', 'token' => csrf_token()], '已退出登录。');
        }

        return $this->redirect('/login');
    }

    /**
     * 当前登录用户。
     */
    public function me(): JsonResponse
    {
        return $this->success(['user' => $this->auth->user()->toArray()]);
    }

    /**
     * 邮箱是否可用 —— 供注册表单实时校验。
     */
    public function checkEmail(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email')));

        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->success(['available' => null]);
        }

        return $this->success([
            'available' => User::findByEmail($email) === null,
        ]);
    }
}
