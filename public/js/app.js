/**
 * 登录 / 注册页面逻辑 —— 完全由 Lumia.js 驱动。
 *
 * 演示点：
 *   v-model 双向绑定、computed 派生校验与密码强度、
 *   watch + 防抖做邮箱可用性异步校验、
 *   提交时把服务端的字段级错误合并回表单。
 */
(function () {
  'use strict';

  const root = document.getElementById('app');

  // CSRF 令牌由 Blade 模板写进 meta，交给 http 客户端统一携带
  Lumia.http.token = document.querySelector('meta[name="csrf-token"]').content;

  const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
  const NAME_RE = /^[一-龥A-Za-z0-9_-]+$/;

  Lumia.createApp({
    data() {
      return {
        // 初始模式由服务端渲染时决定（/login 还是 /register）
        mode: root.dataset.mode || 'login',

        form: {
          name: '',
          email: '',
          password: '',
          password_confirmation: '',
          remember: false,
          agree: false,
        },

        // 已经交互过的字段，用于控制何时展示错误
        touched: {},

        // 服务端返回的字段级错误
        serverErrors: {},

        alert: { type: '', message: '' },

        submitting: false,
        showPassword: false,

        emailChecking: false,
        emailAvailable: null,
      };
    },

    computed: {
      /** 前端校验规则，与后端 Validator 的规则保持一致 */
      errors() {
        const form = this.form;
        const isRegister = this.mode === 'register';
        const result = {};

        if (isRegister) {
          if (!form.name) result.name = '昵称不能为空。';
          else if (form.name.length < 2 || form.name.length > 20) result.name = '昵称长度需为 2-20 个字符。';
          else if (!NAME_RE.test(form.name)) result.name = '昵称只能包含中英文、数字、下划线和短横线。';
        }

        if (!form.email) result.email = '邮箱不能为空。';
        else if (!EMAIL_RE.test(form.email)) result.email = '请输入有效的邮箱地址。';
        else if (isRegister && this.emailAvailable === false) result.email = '该邮箱已被注册。';

        if (!form.password) result.password = '密码不能为空。';
        else if (isRegister && (form.password.length < 6 || form.password.length > 32)) {
          result.password = '密码长度需为 6-32 位。';
        }

        if (isRegister) {
          if (!form.password_confirmation) result.password_confirmation = '请再次输入密码。';
          else if (form.password_confirmation !== form.password) result.password_confirmation = '两次输入的密码不一致。';

          if (!form.agree) result.agree = '请先同意用户协议。';
        }

        // 服务端错误优先级更高
        Object.keys(this.serverErrors).forEach((key) => {
          result[key] = this.serverErrors[key];
        });

        return result;
      },

      /** 密码强度：长度 + 字符种类 */
      strength() {
        const value = this.form.password || '';
        let score = 0;

        if (value.length >= 6) score++;
        if (value.length >= 10) score++;
        if (/[a-z]/.test(value) && /[A-Z]/.test(value)) score++;
        if (/\d/.test(value)) score++;
        if (/[^\w\s]/.test(value)) score++;

        const levels = [
          { level: 'weak', label: '偏弱', percent: 25 },
          { level: 'weak', label: '偏弱', percent: 30 },
          { level: 'fair', label: '一般', percent: 55 },
          { level: 'good', label: '较强', percent: 75 },
          { level: 'strong', label: '很强', percent: 100 },
        ];

        return levels[Math.min(score, levels.length - 1)];
      },

      canSubmit() {
        return Object.keys(this.errors).length === 0 && !this.emailChecking;
      },
    },

    watch: {
      // 服务端错误是上一次提交的快照，用户一改动就作废，
      // 否则错误会一直挂着，把提交按钮永久禁用。
      'form.name': function () { delete this.serverErrors.name; },
      'form.password': function () { delete this.serverErrors.password; },
      'form.password_confirmation': function () { delete this.serverErrors.password_confirmation; },
      'form.agree': function () { delete this.serverErrors.agree; },

      /** 邮箱变化时防抖查询是否已被注册 */
      'form.email': function (value) {
        this.emailAvailable = null;
        delete this.serverErrors.email;

        clearTimeout(this._emailTimer);

        if (this.mode !== 'register' || !EMAIL_RE.test(value || '')) {
          this.emailChecking = false;
          return;
        }

        this.emailChecking = true;

        this._emailTimer = setTimeout(() => {
          Lumia.http.post('/api/auth/check-email', { email: value })
            .then((result) => {
              // 请求返回时用户可能已经改了邮箱，丢弃过期结果
              if (this.form.email !== value) return;
              this.emailAvailable = result.data.available;
            })
            .catch(() => { this.emailAvailable = null; })
            .finally(() => {
              if (this.form.email === value) this.emailChecking = false;
            });
        }, 400);
      },
    },

    methods: {
      switchMode(mode) {
        if (this.mode === mode) return;

        this.mode = mode;
        this.touched = {};
        this.serverErrors = {};
        this.alert = { type: '', message: '' };
        this.emailAvailable = null;

        // 地址栏跟着变，刷新后仍停在同一个标签页
        history.replaceState(null, '', mode === 'login' ? '/login' : '/register');
      },

      touch(field) {
        this.touched[field] = true;
      },

      /** 字段有错误且用户已经交互过 */
      invalid(field) {
        return !!this.errors[field] && !!this.touched[field];
      },

      /** 字段已填写且无错误 */
      valid(field) {
        return !this.errors[field] && !!this.touched[field] && !!this.form[field];
      },

      errorOf(field) {
        return this.errors[field] || '';
      },

      notice(message) {
        this.alert = { type: 'info', message: message };
      },

      async submit() {
        // 提交时把所有字段标记为已交互，错误一次性显示出来
        ['name', 'email', 'password', 'password_confirmation', 'agree'].forEach((field) => {
          this.touched[field] = true;
        });

        this.serverErrors = {};

        if (!this.canSubmit) {
          this.alert = { type: 'error', message: '请先修正表单中的问题。' };
          return;
        }

        this.submitting = true;
        this.alert = { type: '', message: '' };

        const isLogin = this.mode === 'login';

        const payload = isLogin
          ? {
              email: this.form.email,
              password: this.form.password,
              remember: this.form.remember,
            }
          : {
              name: this.form.name,
              email: this.form.email,
              password: this.form.password,
              password_confirmation: this.form.password_confirmation,
              agree: this.form.agree,
            };

        try {
          const result = await Lumia.http.post(
            isLogin ? '/api/auth/login' : '/api/auth/register',
            payload
          );

          // 服务端在登录后重建了会话，令牌随之更新
          if (result.data && result.data.token) Lumia.http.token = result.data.token;

          this.alert = { type: 'success', message: result.message };

          // 留一点时间让用户看到成功提示
          setTimeout(() => {
            window.location.href = (result.data && result.data.redirect) || '/home';
          }, 600);
        } catch (e) {
          // 422 会带上字段级错误
          if (e.errors) {
            Object.keys(e.errors).forEach((field) => {
              const value = e.errors[field];
              this.serverErrors[field] = Array.isArray(value) ? value[0] : value;
            });
          }

          this.alert = {
            type: 'error',
            message: e.message || '请求失败，请稍后重试。',
          };

          this.submitting = false;
          return;
        }

        this.submitting = false;
      },
    },

    mounted() {
      console.log('[Lumia] 登录页已挂载，当前模式：' + this.mode);

      const first = this.mode === 'login' ? 'email' : 'name';
      const input = document.getElementById(first);

      if (input) input.focus();
    },
  }).mount('#app');
})();
