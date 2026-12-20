<?php

namespace App\Exceptions;

use RuntimeException;

/** Biznes qoidasi buzilganda (422). Xabar foydalanuvchiga ko‘rsatiladi. */
class BusinessRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly array $errors = [], public readonly string $errorCode = 'business_rule', public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
