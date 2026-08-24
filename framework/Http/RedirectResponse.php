<?php

namespace Lumia\Http;

use Lumia\Session\Session;

class RedirectResponse extends Response
{
    /** @var string */
    protected $targetUrl;

    /** @var Session|null */
    protected $session;

    public function __construct(string $url, int $status = 302, array $headers = [])
    {
        $this->targetUrl = $url;

        $headers['Location'] = $url;

        parent::__construct(
            sprintf('<!DOCTYPE html><html><head><meta charset="UTF-8">'
                .'<meta http-equiv="refresh" content="0;url=%s"></head>'
                .'<body>正在跳转到 <a href="%1$s">%1$s</a></body></html>', htmlspecialchars($url, ENT_QUOTES)),
            $status,
            $headers
        );
    }

    public function setSession(Session $session): self
    {
        $this->session = $session;

        return $this;
    }

    public function getTargetUrl(): string
    {
        return $this->targetUrl;
    }

    /**
     * 闪存数据到下一次请求。
     *
     * @param  string|array  $key
     * @param  mixed  $value
     */
    public function with($key, $value = null): self
    {
        $data = is_array($key) ? $key : [$key => $value];

        foreach ($data as $k => $v) {
            $this->session->flash($k, $v);
        }

        return $this;
    }

    /**
     * 闪存验证错误。
     */
    public function withErrors(array $errors): self
    {
        $this->session->flash('errors', $errors);

        return $this;
    }

    /**
     * 闪存旧输入，供表单回填。
     */
    public function withInput(array $input = []): self
    {
        $this->session->flash('_old_input', $input);

        return $this;
    }
}
