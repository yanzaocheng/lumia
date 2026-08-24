# Lumia

一套自己写的 **PHP 框架**（结构参考 Laravel）+ **JS 框架**（响应式模型参考 Vue），
并用这两者实现了一个可用的登录 / 注册页面。

零第三方依赖：没有 Composer，没有 npm，没有构建步骤。

```
php -S 127.0.0.1:8000 -t public
# 打开 http://127.0.0.1:8000
```

要求 PHP >= 7.4（开发环境为 PHP 8.0）。默认使用 JSON 文件存储，无需数据库。

---

## 一、Lumia PHP 框架

### 目录

```
framework/
├── Container/      服务容器：绑定、单例、反射自动注入、循环依赖检测
├── Foundation/     Application：装配容器、加载配置与路由、HTTP 生命周期
├── Http/           Request / Response / JsonResponse / RedirectResponse
│   └── Middleware/ TrimStrings、VerifyCsrfToken、Authenticate、Guest、Throttle
├── Routing/        Router / Route / Controller：路由参数、分组、命名路由、中间件管道
├── Database/       Connection / QueryBuilder / Model（Eloquent 风格）
│   └── Drivers/    JsonDriver（文件存储）、MysqlDriver（PDO）
├── Validation/     Validator：Laravel 式规则串，中文提示
├── Session/        Session：闪存、旧输入、CSRF 令牌
├── Auth/           AuthManager：bcrypt 校验、会话守卫
├── View/           Factory / Compiler：Blade 风格模板引擎 + 编译缓存
├── Exceptions/     Handler：异常 → HTTP 响应（HTML / JSON 双通道）
└── Support/        Arr / Str / Config / helpers.php
```

### 路由

```php
$router->get('/users/{id}', [UserController::class, 'show'])
       ->where('id', '\d+')
       ->name('users.show');

$router->group(['prefix' => 'admin', 'middleware' => ['auth', 'throttle:60,1']], function ($router) {
    $router->post('/posts', [PostController::class, 'store']);
});
```

控制器返回值会自动规整：`View` → HTML，数组 / `JsonSerializable` → JSON，`null` → 204。

中间件是标准的洋葱模型，`handle($request, $next, ...$params)`；
`throttle:10,1` 这样的参数会被解析后传给第三、四个形参。
全局中间件在 `config/app.php` 的 `middleware` 中声明。

### ORM

```php
class User extends Model
{
    protected $fillable = ['name', 'email', 'password'];
    protected $hidden = ['password'];          // 序列化时剔除
    protected $casts = ['id' => 'integer'];

    // 修改器：赋值时自动 bcrypt
    public function setPasswordAttribute($value) { ... }
}

User::where('email', $email)->first();
User::query()->whereIn('id', [1, 2])->orderBy('id', 'desc')->limit(10)->get();
User::create(['name' => 'Tom', 'email' => 'tom@example.com', 'password' => 'secret']);
```

`QueryBuilder` 把查询描述成结构化数组，再交给驱动翻译：

* `JsonDriver` —— 每张表一个 JSON 文件，写操作在 `flock` 排他锁内完成，开箱即用；
* `MysqlDriver` —— 编译为带占位符的 SQL，标识符做白名单校验。

切换驱动只需改 `config/database.php` 的 `default`，业务代码不动。
切到 MySQL 时用模型上的 `$schema` 建表：`User::migrate();`

### 验证器

```php
$data = $this->validate($request, [
    'email'    => 'required|email|max:120|unique:users,email',
    'password' => 'required|between:6,32|confirmed',
    'agree'    => 'accepted',
], $messages, ['email' => '邮箱']);
```

已实现 `required` `email` `url` `min` `max` `between` `confirmed` `same` `different`
`numeric` `integer` `string` `alpha_dash` `alpha_num` `in` `regex` `accepted`
`mobile` `unique` `exists`。

验证失败抛 `ValidationException`，由 `Handler` 按请求类型分流：
JSON 请求收到 `422 + errors`，普通表单则重定向回上一页并闪存错误与旧输入。

### 模板引擎

`{{ }}` `{!! !!}` `{{-- --}}`、`@if/@elseif/@else`、`@foreach/@forelse`、`@for`、`@while`、
`@extends/@section/@yield/@parent/@show`、`@include`、`@push/@stack`、
`@csrf`、`@method`、`@auth/@guest`、`@error`、`@json`、`@php`、`@verbatim`。

模板编译成原生 PHP 并缓存在 `storage/framework/views`，源文件更新后自动重编译。

因为前端框架也用 `{{ }}`，模板里写 `@{{ x }}` 即可原样输出交给 Lumia.js。

---

## 二、Lumia.js 前端框架

单文件 `public/js/lumia.js`，无需构建。

### 响应式

`Proxy` 拦截 `get/set/deleteProperty/ownKeys/has`，配合 `track` / `trigger` 做依赖收集。
`ownKeys` 的追踪让 `Object.keys()` 也能对「新增 / 删除属性」作出反应。
更新经微任务队列去重后统一 flush，`nextTick()` 返回的 Promise 保证 DOM 已更新。

```js
const state = reactive({ count: 0 });
const double = computed(() => state.count * 2);
watch(() => state.count, (now, before) => console.log(now, before));
effect(() => console.log(double.value));
```

### 指令

`v-model`（含 `.lazy` `.number` `.trim`，支持 input/textarea/checkbox/radio/select）、
`v-if` / `v-else-if` / `v-else`、`v-for`、`v-show`、`v-bind`(`:`)、`v-on`(`@`)、
`v-text`、`v-html`、`v-cloak`、`ref`、`{{ }}` 插值。

事件修饰符：`.prevent` `.stop` `.once` `.self` `.capture` `.enter` `.esc` `.tab` 等。

`:class` 支持字符串 / 数组 / 对象，并保留模板里写死的静态 class。

### 应用与组件

```js
Lumia.createApp({
    data()     { return { keyword: '' }; },
    computed:  { filtered() { ... } },
    watch:     { 'form.email': function (value) { ... } },   // 支持点路径
    methods:   { submit() { ... } },
    mounted()  { ... },
}).component('user-card', { template: '...', ... })
  .mount('#app');
```

`Lumia.http` 是一层 fetch 封装，自动带上 CSRF 令牌，
非 2xx 时抛出 `{ status, message, errors }`，与后端的响应结构对齐。

---

## 三、登录 / 注册示例

页面骨架由 PHP 模板渲染，表单交互完全由 Lumia.js 驱动，两者通过 JSON 接口通信。

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `/login` `/register` | 同一个页面，前端可切换标签 |
| POST | `/api/auth/register` | 注册，限流 10 次/分钟 |
| POST | `/api/auth/login` | 登录，限流 10 次/分钟 |
| POST | `/api/auth/logout` | 登出 |
| GET | `/api/auth/me` | 当前用户（需登录） |
| POST | `/api/auth/check-email` | 邮箱是否可用，供前端实时校验 |
| GET | `/home` | 登录后的控制台（需登录） |

前端做了：标签切换、逐字段校验、密码强度条、邮箱可用性防抖查询（400ms）、
提交锁定与加载态、服务端字段错误回填。

安全方面：

* 密码 bcrypt 哈希，模型修改器保证明文不会入库，`$hidden` 保证不会出现在响应里；
* 登录失败不区分「账号不存在」与「密码错误」，且账号不存在时也走一次哈希校验，避免通过耗时枚举；
* 登录成功后重建会话（防会话固定），并把新的 CSRF 令牌回传给前端；
* 所有写操作校验 CSRF 令牌，用 `hash_equals` 做恒定时间比较；
* 限流中间件排在业务中间件之前，避免被提前短路。

---

## 四、测试

```bash
php -S 127.0.0.1:8123 -t public      # 一个终端
python tests/e2e.py                   # 另一个终端
```

27 项端到端断言，覆盖 CSRF 拦截、注册校验、邮箱唯一性、登录、会话、
中间件跳转、404 / 405、限流。

清空演示数据：删除 `storage/database/users.json`。

---

## 五、目录

```
app/          业务代码（控制器、模型）
bootstrap/    自动加载与应用引导
config/       app.php / database.php
framework/    框架本体
public/       入口 index.php、lumia.js、app.js、app.css
resources/    Blade 模板
routes/       web.php / api.php
storage/      JSON 数据、会话、模板缓存、日志
tests/        端到端测试
```
