<?php

namespace Lumia\Exceptions;

use Lumia\Foundation\Application;
use Lumia\Http\JsonResponse;
use Lumia\Http\RedirectResponse;
use Lumia\Http\Request;
use Lumia\Http\Response;
use Lumia\Validation\ValidationException;

/**
 * 统一异常处理：把异常转成合适的 HTTP 响应。
 */
class Handler
{
    /** @var Application */
    protected $app;

    public function __construct(Application $app)
    {
        $this->app = $app;
    }

    public function render(Request $request, \Throwable $e): Response
    {
        $this->report($e);

        if ($e instanceof ValidationException) {
            return $this->renderValidation($request, $e);
        }

        if ($e instanceof HttpException) {
            return $this->renderHttp($request, $e);
        }

        return $this->renderServerError($request, $e);
    }

    protected function renderValidation(Request $request, ValidationException $e): Response
    {
        if ($request->wantsJson()) {
            return new JsonResponse([
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        }

        $referer = $request->header('Referer', '/');

        return (new RedirectResponse($referer))
            ->setSession($this->app->make('session'))
            ->withErrors($e->firstErrors())
            ->withInput($request->except(['password', 'password_confirmation', '_token']));
    }

    protected function renderHttp(Request $request, HttpException $e): Response
    {
        $status = $e->getStatusCode();
        $message = $e->getMessage() ?: '请求出错。';

        if ($request->wantsJson()) {
            return new JsonResponse(['message' => $message], $status, $e->getHeaders());
        }

        $view = $this->app->make('view');

        if ($view->exists("errors.{$status}")) {
            return new Response($view->render("errors.{$status}", ['message' => $message]), $status, $e->getHeaders());
        }

        return new Response($this->errorPage($status, $message), $status, $e->getHeaders());
    }

    protected function renderServerError(Request $request, \Throwable $e): Response
    {
        $debug = $this->app->isDebug();

        if ($request->wantsJson()) {
            $payload = ['message' => $debug ? $e->getMessage() : '服务器内部错误。'];

            if ($debug) {
                $payload['exception'] = get_class($e);
                $payload['file'] = $e->getFile().':'.$e->getLine();
                $payload['trace'] = array_slice(explode("\n", $e->getTraceAsString()), 0, 15);
            }

            return new JsonResponse($payload, 500);
        }

        if (! $debug) {
            return new Response($this->errorPage(500, '服务器内部错误。'), 500);
        }

        return new Response($this->debugPage($e), 500);
    }

    protected function report(\Throwable $e): void
    {
        if ($e instanceof ValidationException) {
            return;
        }

        $logPath = $this->app->storagePath('logs');

        if (! is_dir($logPath)) {
            mkdir($logPath, 0777, true);
        }

        $line = sprintf(
            "[%s] %s: %s in %s:%d\n%s\n\n",
            date('Y-m-d H:i:s'),
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        );

        file_put_contents($logPath.DIRECTORY_SEPARATOR.'lumia.log', $line, FILE_APPEND | LOCK_EX);
    }

    protected function errorPage(int $status, string $message): string
    {
        $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$status}</title>
<style>
  body{margin:0;height:100vh;display:flex;align-items:center;justify-content:center;
       font-family:system-ui,-apple-system,"Segoe UI","Microsoft YaHei",sans-serif;
       background:#0f172a;color:#e2e8f0}
  .box{text-align:center}
  h1{font-size:72px;margin:0;font-weight:700;letter-spacing:-2px;
     background:linear-gradient(135deg,#818cf8,#c084fc);-webkit-background-clip:text;
     -webkit-text-fill-color:transparent}
  p{color:#94a3b8;margin:12px 0 24px}
  a{color:#818cf8;text-decoration:none;border:1px solid #334155;padding:8px 20px;border-radius:8px}
  a:hover{background:#1e293b}
</style>
</head>
<body><div class="box"><h1>{$status}</h1><p>{$message}</p><a href="/">返回首页</a></div></body>
</html>
HTML;
    }

    protected function debugPage(\Throwable $e): string
    {
        $class = get_class($e);
        $message = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        $file = htmlspecialchars($e->getFile(), ENT_QUOTES, 'UTF-8');
        $line = $e->getLine();
        $trace = htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<title>{$class}</title>
<style>
  body{margin:0;padding:40px;background:#0f172a;color:#e2e8f0;
       font-family:ui-monospace,SFMono-Regular,Consolas,"Microsoft YaHei",monospace;line-height:1.6}
  .tag{display:inline-block;background:#7f1d1d;color:#fecaca;padding:4px 10px;border-radius:6px;font-size:12px}
  h1{font-size:22px;margin:16px 0 8px;color:#f8fafc}
  .loc{color:#94a3b8;font-size:13px;margin-bottom:24px}
  pre{background:#1e293b;padding:20px;border-radius:10px;overflow:auto;font-size:12px;color:#cbd5e1}
</style>
</head>
<body>
  <span class="tag">{$class}</span>
  <h1>{$message}</h1>
  <div class="loc">{$file} : {$line}</div>
  <pre>{$trace}</pre>
</body>
</html>
HTML;
    }
}
