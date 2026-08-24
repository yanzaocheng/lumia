<?php

namespace Lumia\Routing;

use Lumia\Http\JsonResponse;
use Lumia\Http\RedirectResponse;
use Lumia\Http\Request;
use Lumia\Validation\Validator;
use Lumia\View\View;

/**
 * 控制器基类。
 */
abstract class Controller
{
    /**
     * 验证请求数据，失败自动抛 ValidationException。
     */
    protected function validate(Request $request, array $rules, array $messages = [], array $attributes = []): array
    {
        return Validator::make($request->all(), $rules, $messages, $attributes)->validate();
    }

    protected function view(string $view, array $data = []): View
    {
        return view($view, $data);
    }

    /**
     * @param  mixed  $data
     */
    protected function json($data = [], int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status);
    }

    /**
     * 统一的成功响应结构。
     *
     * @param  mixed  $data
     */
    protected function success($data = null, string $message = '操作成功'): JsonResponse
    {
        return new JsonResponse([
            'code' => 0,
            'message' => $message,
            'data' => $data,
        ]);
    }

    /**
     * 统一的失败响应结构。
     */
    protected function error(string $message = '操作失败', int $status = 400, array $errors = []): JsonResponse
    {
        $payload = ['code' => $status, 'message' => $message];

        if ($errors) {
            $payload['errors'] = $errors;
        }

        return new JsonResponse($payload, $status);
    }

    protected function redirect(string $url): RedirectResponse
    {
        return redirect($url);
    }
}
