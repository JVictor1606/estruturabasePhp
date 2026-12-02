<?php

declare(strict_types=1);

namespace Src\Shared\Http;

interface IMiddleware
{
    public function handle(): void;
}
