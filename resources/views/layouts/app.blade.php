<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name'))</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('styles')
</head>
<body>
    <div class="backdrop">
        <span class="orb orb-1"></span>
        <span class="orb orb-2"></span>
        <span class="orb orb-3"></span>
    </div>

    @yield('content')

    <footer class="page-footer">
        {{ config('app.name') }} PHP 框架 v{{ app()->version() }} · Lumia.js 视图层
        · 数据驱动 <code>{{ app('db')->getDriverName() }}</code>
    </footer>

    <script src="{{ asset('js/lumia.js') }}"></script>
    @stack('scripts')
</body>
</html>
