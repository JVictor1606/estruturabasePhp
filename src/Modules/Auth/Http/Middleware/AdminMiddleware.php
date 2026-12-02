<?php

declare(strict_types=1);

namespace Src\Modules\Auth\Http\Middleware;

use Src\Modules\Auth\Services\IAuthService;
use Src\Shared\Http\IMiddleware;
use Src\Shared\Support\Url;

class AdminMiddleware implements IMiddleware
{
    private IAuthService $authService;

    public function __construct(IAuthService $authService)
    {
        $this->authService = $authService;
    }
    public function handle(): void
    {
        if (! $this->authService->checkAdmin()) {
            Url::redirect('/home');
        }
    }
}
