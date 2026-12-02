<?php

declare(strict_types=1);

namespace Src\Modules\Auth\Http\Middleware;

use Src\Modules\Auth\Services\IAuthService;
use Src\Shared\Http\IMiddleware;
use Src\Shared\Support\Url;

class GuestMiddleware implements IMiddleware
{
    private IAuthService $authService;
    public function __construct(IAuthService $authService)
    {
        $this->authService = $authService;
    }
    public function handle(): void
    {
        if (! isset($_SESSION['user_id'])) {
            return;
        }
        Url::redirect($this->authService->checkAdmin() ? '/admin' : '/home');
    }
}
