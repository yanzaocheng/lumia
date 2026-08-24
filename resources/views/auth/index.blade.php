@extends('layouts.app')

@section('title', '登录 / 注册 · '.config('app.name'))

@section('content')
<main class="auth" id="app" v-cloak data-mode="{{ $mode }}">
    <section class="card">

        <div class="card-head">
            <div class="logo">L</div>
            <h1>@{{ mode === 'login' ? '欢迎回来' : '创建账号' }}</h1>
            <p class="subtitle">
                @{{ mode === 'login' ? '登录后继续你的工作' : '只需几秒，即可开始使用' }}
            </p>
        </div>

        <div class="tabs" role="tablist">
            <button type="button" class="tab" :class="{ active: mode === 'login' }"
                    @click="switchMode('login')">登录</button>
            <button type="button" class="tab" :class="{ active: mode === 'register' }"
                    @click="switchMode('register')">注册</button>
            <span class="tab-slider" :style="{ transform: mode === 'login' ? 'translateX(0)' : 'translateX(100%)' }"></span>
        </div>

        {{-- 服务端返回的全局提示 --}}
        <div class="alert" v-if="alert.message" :class="'alert-' + alert.type">
            <span class="alert-icon">@{{ alert.type === 'success' ? '✓' : '!' }}</span>
            <span>@{{ alert.message }}</span>
        </div>

        {{-- 由 PHP 会话闪存的提示（例如未登录被拦截时） --}}
        @if (session()->get('status'))
            <div class="alert alert-info">
                <span class="alert-icon">i</span>
                <span>{{ session()->get('status') }}</span>
            </div>
        @endif

        <form class="form" @submit.prevent="submit" novalidate>

            {{-- 昵称：仅注册时出现 --}}
            <div class="field" v-if="mode === 'register'">
                <label for="name">昵称</label>
                <div class="control">
                    <input id="name" type="text" autocomplete="nickname" placeholder="给自己起个名字"
                           v-model.trim="form.name"
                           :class="{ invalid: invalid('name'), valid: valid('name') }"
                           @blur="touch('name')">
                </div>
                <p class="tip error" v-if="invalid('name')">@{{ errorOf('name') }}</p>
            </div>

            {{-- 邮箱 --}}
            <div class="field">
                <label for="email">邮箱</label>
                <div class="control">
                    <input id="email" type="email" autocomplete="email" placeholder="you@example.com"
                           v-model.trim="form.email"
                           :class="{ invalid: invalid('email'), valid: valid('email') }"
                           @blur="touch('email')">
                    <span class="control-status" v-if="emailChecking">…</span>
                </div>
                <p class="tip error" v-if="invalid('email')">@{{ errorOf('email') }}</p>
                <p class="tip ok" v-else-if="mode === 'register' && emailAvailable === true">
                    该邮箱可以使用
                </p>
            </div>

            {{-- 密码 --}}
            <div class="field">
                <label for="password">
                    密码
                    <a class="link-mini" href="#" v-if="mode === 'login'"
                       @click.prevent="notice('演示项目，暂未实现找回密码。')">忘记密码？</a>
                </label>
                <div class="control">
                    <input id="password" :type="showPassword ? 'text' : 'password'"
                           :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
                           placeholder="至少 6 位"
                           v-model="form.password"
                           :class="{ invalid: invalid('password'), valid: valid('password') }"
                           @blur="touch('password')">
                    <button type="button" class="control-toggle" @click="showPassword = !showPassword"
                            :aria-label="showPassword ? '隐藏密码' : '显示密码'">
                        @{{ showPassword ? '隐藏' : '显示' }}
                    </button>
                </div>
                <p class="tip error" v-if="invalid('password')">@{{ errorOf('password') }}</p>

                {{-- 密码强度：注册时实时计算 --}}
                <div class="strength" v-if="mode === 'register' && form.password">
                    <div class="strength-bar">
                        <span class="strength-fill" :class="'level-' + strength.level"
                              :style="{ width: strength.percent + '%' }"></span>
                    </div>
                    <span class="strength-text" :class="'level-' + strength.level">@{{ strength.label }}</span>
                </div>
            </div>

            {{-- 确认密码：仅注册 --}}
            <div class="field" v-if="mode === 'register'">
                <label for="password_confirmation">确认密码</label>
                <div class="control">
                    <input id="password_confirmation" :type="showPassword ? 'text' : 'password'"
                           autocomplete="new-password" placeholder="再输入一次"
                           v-model="form.password_confirmation"
                           :class="{ invalid: invalid('password_confirmation'), valid: valid('password_confirmation') }"
                           @blur="touch('password_confirmation')">
                </div>
                <p class="tip error" v-if="invalid('password_confirmation')">
                    @{{ errorOf('password_confirmation') }}
                </p>
            </div>

            {{-- 记住我 / 用户协议 --}}
            <div class="field-row" v-if="mode === 'login'">
                <label class="checkbox">
                    <input type="checkbox" v-model="form.remember">
                    <span>记住我</span>
                </label>
            </div>

            <div class="field" v-else>
                <label class="checkbox">
                    <input type="checkbox" v-model="form.agree" @change="touch('agree')">
                    <span>我已阅读并同意 <a href="#" @click.prevent="notice('这是演示用的用户协议。')">用户协议</a></span>
                </label>
                <p class="tip error" v-if="invalid('agree')">@{{ errorOf('agree') }}</p>
            </div>

            <button type="submit" class="submit" :disabled="submitting || !canSubmit">
                <span class="spinner" v-if="submitting"></span>
                <span>@{{ submitting ? '处理中…' : (mode === 'login' ? '登 录' : '注 册') }}</span>
            </button>

            <p class="switch">
                @{{ mode === 'login' ? '还没有账号？' : '已经有账号了？' }}
                <a href="#" @click.prevent="switchMode(mode === 'login' ? 'register' : 'login')">
                    @{{ mode === 'login' ? '立即注册' : '去登录' }}
                </a>
            </p>
        </form>
    </section>

    <aside class="hints">
        <h2>这个页面在演示什么</h2>
        <ul>
            <li><b>PHP 侧</b>：路由 → 中间件（guest / csrf / throttle）→ 控制器 → 验证器 → 模型，模板由 Blade 风格引擎渲染。</li>
            <li><b>JS 侧</b>：整个表单由 Lumia.js 驱动，<code>v-model</code> 双向绑定、<code>computed</code> 算强度、<code>watch</code> 防抖查邮箱。</li>
            <li>密码用 bcrypt 哈希存储，登录失败不区分“账号不存在”与“密码错误”。</li>
        </ul>
    </aside>
</main>
@endsection

@push('scripts')
    <script src="{{ asset('js/app.js') }}"></script>
@endpush
