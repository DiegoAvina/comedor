<?php

namespace App\Services\Hikvision;

use RuntimeException;

class HikvisionException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $credencialesRechazadas = false)
    {
        parent::__construct($message);
    }
}
