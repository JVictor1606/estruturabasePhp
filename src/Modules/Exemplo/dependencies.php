<?php

declare(strict_types=1);

use Src\Core\Container;
use Src\Core\Database;
use Src\Modules\Auditoria\Services\IAuditoriaService;
use Src\Modules\Exemplo\Services\ExemploService;
use Src\Modules\Exemplo\Services\IExemploService;
use Src\Modules\Exemplo\Domain\IExemploRepository;
use Src\Modules\Exemplo\Http\Controllers\ExemploController;
use Src\Modules\Exemplo\Infrastructure\AuditoriaExemplo;
use Src\Modules\Exemplo\Infrastructure\ExemploRepository;

Container::set(IExemploRepository::class, static function () {
    return new AuditoriaExemplo(
        new ExemploRepository(Container::get(Database::class)),
        Container::get(IAuditoriaService::class)
    );
});

Container::set(IExemploService::class, static function () {
    return new ExemploService(Container::get(IExemploRepository::class));
});

Container::set(ExemploController::class, static function () {
    return new ExemploController(Container::get(IExemploService::class));
});
