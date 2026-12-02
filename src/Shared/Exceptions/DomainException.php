<?php

declare(strict_types=1);

namespace Src\Shared\Exceptions;

use Src\Shared\Enums\HttpStatus;

abstract class DomainException extends \Exception
{
    protected int $statusCode = HttpStatus::BAD_REQUEST->value;

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}
