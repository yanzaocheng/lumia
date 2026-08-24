<?php

namespace Lumia\View;

/**
 * 单个视图实例，延迟渲染。
 */
class View
{
    /** @var Factory */
    protected $factory;

    /** @var string */
    protected $view;

    /** @var array */
    protected $data;

    public function __construct(Factory $factory, string $view, array $data = [])
    {
        $this->factory = $factory;
        $this->view = $view;
        $this->data = $data;
    }

    /**
     * 追加数据。
     *
     * @param  string|array  $key
     * @param  mixed  $value
     */
    public function with($key, $value = null): self
    {
        if (is_array($key)) {
            $this->data = array_merge($this->data, $key);
        } else {
            $this->data[$key] = $value;
        }

        return $this;
    }

    public function render(): string
    {
        return $this->factory->render($this->view, $this->data);
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function getName(): string
    {
        return $this->view;
    }

    public function __toString(): string
    {
        return $this->render();
    }
}
