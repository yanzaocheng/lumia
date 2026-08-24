<?php

namespace Lumia\Http;

class JsonResponse extends Response
{
    /** @var mixed */
    protected $data;

    /**
     * @param  mixed  $data
     */
    public function __construct($data = [], int $status = 200, array $headers = [])
    {
        $this->data = $data;

        $headers['Content-Type'] = 'application/json; charset=UTF-8';

        parent::__construct(
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $status,
            $headers
        );
    }

    /**
     * @return mixed
     */
    public function getData()
    {
        return $this->data;
    }
}
