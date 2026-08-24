# -*- coding: utf-8 -*-
"""
Lumia 端到端冒烟测试。

用法：
    php -S 127.0.0.1:8123 -t public      # 另开一个终端
    python tests/e2e.py [base_url]

覆盖：CSRF、注册校验、唯一性、登录、会话、中间件、404/405。
输出为英文，避免 Windows 终端的编码问题。
"""

import json
import re
import sys
import urllib.request
import urllib.parse
import urllib.error
import http.cookiejar

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8123'

jar = http.cookiejar.CookieJar()
opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))

passed = 0
failed = 0


def check(label, condition, detail=''):
    global passed, failed
    if condition:
        passed += 1
        print('  PASS  ' + label)
    else:
        failed += 1
        print('  FAIL  ' + label + '  -> ' + repr(detail)[:400])


def get(path):
    response = opener.open(BASE + path)
    return response.getcode(), response.read().decode('utf-8'), response.geturl()


def post(path, data, token=None):
    request = urllib.request.Request(
        BASE + path,
        data=json.dumps(data, ensure_ascii=False).encode('utf-8'),
        method='POST',
    )
    request.add_header('Content-Type', 'application/json')
    request.add_header('Accept', 'application/json')
    request.add_header('X-Requested-With', 'XMLHttpRequest')

    if token:
        request.add_header('X-CSRF-TOKEN', token)

    try:
        response = opener.open(request)
        return response.getcode(), response.read().decode('utf-8')
    except urllib.error.HTTPError as error:
        return error.code, error.read().decode('utf-8')


def csrf():
    """从任意页面的 meta 标签取当前会话的 CSRF 令牌。"""
    _, html, _ = get('/login')
    matched = re.search(r'name="csrf-token" content="([^"]+)"', html)
    return matched.group(1) if matched else ''


print('=== 1. CSRF protection ===')
token = csrf()
code, body = post('/api/auth/register', {
    'name': 'nocsrf', 'email': 'a@b.com',
    'password': 'secret123', 'password_confirmation': 'secret123', 'agree': True,
})
check('request without token is rejected (419)', code == 419, (code, body))

print('=== 2. Register ===')
token = csrf()
code, body = post('/api/auth/register', {
    'name': '张小明', 'email': 'ZHANG@Example.COM',
    'password': 'Secret#123', 'password_confirmation': 'Secret#123', 'agree': True,
}, token)
data = json.loads(body)
user = data.get('data', {}).get('user', {}) if code == 200 else {}
check('register succeeds (200)', code == 200, (code, body))
check('chinese name stored correctly', user.get('name') == '张小明', body)
check('email normalised to lowercase', user.get('email') == 'zhang@example.com', body)
check('password never returned', 'password' not in json.dumps(user), body)
check('fresh csrf token returned', bool(data.get('data', {}).get('token')), body)

token = data['data']['token']

print('=== 3. Session established ===')
code, html, _ = get('/home')
check('/home reachable after register', code == 200 and '张小明' in html, code)

code, _, url = get('/login')
check('guest middleware redirects logged-in user away from /login', url.endswith('/home'), url)

print('=== 4. Logout ===')
code, body = post('/api/auth/logout', {}, token)
check('logout succeeds', code == 200, (code, body))

code, _, url = get('/home')
check('/home redirects to /login after logout', url.endswith('/login'), url)

print('=== 5. Validation rules ===')
token = csrf()
cases = [
    ({'name': 'a', 'email': 'zhang@example.com', 'password': '123',
      'password_confirmation': '456', 'agree': False}, ['name', 'email', 'password', 'agree']),
    ({'name': 'ok_name', 'email': 'not-an-email', 'password': 'secret123',
      'password_confirmation': 'secret123', 'agree': True}, ['email']),
    ({'name': 'ok_name', 'email': 'new@example.com', 'password': 'secret123',
      'password_confirmation': 'different', 'agree': True}, ['password']),
    ({'name': 'bad name!', 'email': 'new2@example.com', 'password': 'secret123',
      'password_confirmation': 'secret123', 'agree': True}, ['name']),
]

for payload, expected in cases:
    code, body = post('/api/auth/register', payload, token)
    errors = json.loads(body).get('errors', {})
    check('422 with errors on: ' + ','.join(expected),
          code == 422 and all(field in errors for field in expected), (code, body))

code, body = post('/api/auth/register', {
    'name': 'dup', 'email': 'zhang@example.com',
    'password': 'secret123', 'password_confirmation': 'secret123', 'agree': True,
}, token)
check('unique:users rejects duplicate email',
      code == 422 and 'email' in json.loads(body).get('errors', {}), body)

print('=== 6. Login ===')
code, body = post('/api/auth/login', {'email': 'ghost@example.com', 'password': 'secret123'}, token)
check('unknown account -> 422', code == 422, (code, body))
check('does not disclose whether account exists', '不正确' in body, body)

code, body = post('/api/auth/login', {'email': 'zhang@example.com', 'password': 'wrongpass'}, token)
check('wrong password -> 422', code == 422, (code, body))

code, body = post('/api/auth/login', {'email': '  ZHANG@example.com  ', 'password': 'Secret#123'}, token)
check('valid credentials succeed (email trimmed/lowercased)', code == 200, (code, body))
check('redirect target returned',
      code == 200 and json.loads(body)['data']['redirect'] == '/home', body)

if code == 200:
    token = json.loads(body)['data']['token']

print('=== 7. Protected API ===')
response = opener.open(urllib.request.Request(BASE + '/api/auth/me', headers={'Accept': 'application/json'}))
me = json.loads(response.read().decode('utf-8'))
check('/api/auth/me returns current user', me['data']['user']['email'] == 'zhang@example.com', me)
check('login counter increments', me['data']['user']['login_count'] >= 2, me)

print('=== 8. Email availability ===')
code, body = post('/api/auth/check-email', {'email': 'zhang@example.com'}, token)
check('taken email -> available=false', json.loads(body)['data']['available'] is False, body)

code, body = post('/api/auth/check-email', {'email': 'brand-new@example.com'}, token)
check('free email -> available=true', json.loads(body)['data']['available'] is True, body)

print('=== 9. Error handling ===')
try:
    opener.open(BASE + '/no-such-page')
    code = 200
except urllib.error.HTTPError as error:
    code = error.code
check('unknown path -> 404', code == 404, code)

try:
    opener.open(urllib.request.Request(BASE + '/api/auth/login', method='GET'))
    code = 200
except urllib.error.HTTPError as error:
    code = error.code
check('wrong method -> 405', code == 405, code)

print('=== 10. Rate limiting ===')
# 先登出，否则 guest 中间件会先一步返回“已登录”
post('/api/auth/logout', {}, token)
token = csrf()
codes = []
for i in range(13):
    code, _ = post('/api/auth/login', {'email': 'x@y.com', 'password': 'nope'}, token)
    codes.append(code)
check('throttle:10,1 kicks in (429)', 429 in codes, codes)

print('')
print('RESULT: %d passed, %d failed' % (passed, failed))

sys.exit(1 if failed else 0)
