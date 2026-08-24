@extends('layouts.app')

@section('title', '控制台 · '.config('app.name'))

@section('content')
<main class="home" id="app" v-cloak>
    <section class="card card-wide">
        <div class="profile">
            <div class="avatar">{{ $user->initial }}</div>
            <div class="profile-info">
                <h1>{{ $user->name }}</h1>
                <p>{{ $user->email }}</p>
            </div>
            <form method="POST" action="/logout" class="profile-action">
                @csrf
                <button type="submit" class="ghost">退出登录</button>
            </form>
        </div>

        <div class="stats">
            <div class="stat">
                <span class="stat-label">用户 ID</span>
                <span class="stat-value">#{{ $user->id }}</span>
            </div>
            <div class="stat">
                <span class="stat-label">登录次数</span>
                <span class="stat-value">{{ $user->login_count ?? 1 }}</span>
            </div>
            <div class="stat">
                <span class="stat-label">注册时间</span>
                <span class="stat-value">{{ $user->created_at }}</span>
            </div>
            <div class="stat">
                <span class="stat-label">本次登录</span>
                <span class="stat-value">{{ $user->last_login_at }}</span>
            </div>
        </div>

        {{-- 这一块由 Lumia.js 接管：演示 v-for / computed / 事件 --}}
        <div class="panel">
            <div class="panel-head">
                <h2>会话信息</h2>
                <button type="button" class="ghost small" @click="refresh" :disabled="loading">
                    @{{ loading ? '刷新中…' : '重新拉取' }}
                </button>
            </div>

            <p class="panel-note" v-if="error">@{{ error }}</p>

            <ul class="kv" v-else>
                <li v-for="(row, index) in rows">
                    <span class="kv-key">@{{ row.label }}</span>
                    <span class="kv-value">@{{ row.value }}</span>
                </li>
            </ul>

            <p class="panel-note">
                数据来自 <code>GET /api/auth/me</code>，由 Lumia.js 的 http 客户端携带 CSRF 令牌请求。
            </p>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
    Lumia.http.token = document.querySelector('meta[name="csrf-token"]').content;

    Lumia.createApp({
        data() {
            return {
                loading: false,
                error: '',
                user: @json($user->toArray()),
            };
        },

        computed: {
            // 把用户对象摊平成键值列表，交给 v-for 渲染
            rows() {
                const labels = {
                    id: '用户 ID',
                    name: '昵称',
                    email: '邮箱',
                    login_count: '登录次数',
                    last_login_at: '最近登录',
                    created_at: '注册时间',
                };

                return Object.keys(labels)
                    .filter((key) => this.user[key] !== undefined && this.user[key] !== null)
                    .map((key) => ({ label: labels[key], value: String(this.user[key]) }));
            },
        },

        methods: {
            async refresh() {
                this.loading = true;
                this.error = '';

                try {
                    const result = await Lumia.http.get('/api/auth/me');
                    this.user = result.data.user;
                } catch (e) {
                    this.error = e.message || '拉取失败';
                } finally {
                    this.loading = false;
                }
            },
        },

        mounted() {
            console.log('[home] Lumia.js 已挂载，当前用户：' + this.user.name);
        },
    }).mount('#app');
</script>
@endpush
