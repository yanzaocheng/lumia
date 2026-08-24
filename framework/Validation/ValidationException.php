<?php

namespace Lumia\Validation;

class ValidationException extends \Exception
{
    /** @var Validator */
    protected $validator;

    public function __construct(Validator $validator, string $message = '提交的数据验证失败。')
    {
        parent::__construct($message, 422);

        $this->validator = $validator;
    }

    public function validator(): Validator
    {
        return $this->validator;
    }

    /**
     * @return array<string, string[]>
     */
    public function errors(): array
    {
        return $this->validator->errors();
    }

    /**
     * @return array<string, string>
     */
    public function firstErrors(): array
    {
        return $this->validator->firstErrors();
    }
}
