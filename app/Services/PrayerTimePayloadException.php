<?php

namespace App\Services;

use UnexpectedValueException;

class PrayerTimePayloadException extends UnexpectedValueException
{
    public function __construct(string $message, private array $diagnostics = [], private string $kind = 'invalid_payload')
    {
        parent::__construct($message);
    }

    public function failureKind(): string
    {
        return $this->kind;
    }

    public function diagnostics(): array
    {
        return $this->diagnostics;
    }
}
