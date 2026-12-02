<?php

declare(strict_types=1);

use Src\Core\Container;
use Src\Core\Database;
use Src\Modules\Auditoria\Services\AuditoriaService;
use Src\Modules\Auditoria\Services\IAuditoriaService;
use Src\Modules\Auditoria\Domain\IAuditoriaRepository;
use Src\Modules\Auditoria\Infrastructure\AuditoriaRepository;

Container::set(IAuditoriaRepository::class, static function () {
    return new AuditoriaRepository(Container::get(Database::class));
});

Container::set(IAuditoriaService::class, static function () {
    return new AuditoriaService(Container::get(IAuditoriaRepository::class));
});
