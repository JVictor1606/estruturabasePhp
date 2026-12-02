<?php

declare(strict_types=1);

use Src\Core\Container;
use Src\Modules\Auditoria\Services\IAuditoriaService;
use Src\Modules\Exemplo\Services\IExemploService;
use Src\Modules\Home\Http\Controllers\HomeController;

Container::set(HomeController::class, static function () {
    return new HomeController(
        Container::get(IAuditoriaService::class),
        Container::get(IExemploService::class)
    );
});
