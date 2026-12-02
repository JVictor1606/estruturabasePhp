<?php

declare(strict_types=1);

use Src\Modules\Auth\Http\Middleware\AuthMiddleware;
use Src\Modules\Home\Http\Controllers\HomeController;

$router->get('/home', [HomeController::class, 'index'], [AuthMiddleware::class]);
