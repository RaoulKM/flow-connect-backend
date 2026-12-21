<?php

namespace App\Support;

class FlowException extends \RuntimeException
{
    public function __construct(public string $key, public int $status = 422, public array $params = [])
    {
        parent::__construct($key);
    }
}
