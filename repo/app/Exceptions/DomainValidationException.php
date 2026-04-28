<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class DomainValidationException extends HttpException
{
    public function __construct(string $code, string $message, array $details = [])
    {
        parent::__construct(422, $message);
        $this->errorCode = $code;
        $this->details = $details;
    }

    public string $errorCode = 'DOMAIN_VALIDATION';
    public array $details = [];
}
