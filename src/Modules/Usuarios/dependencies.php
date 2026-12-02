<?php

declare(strict_types=1);

use Src\Core\Container;
use Src\Core\Database;
use Src\Modules\Auditoria\Services\IAuditoriaService;
use Src\Modules\Usuarios\Services\IUserService;
use Src\Modules\Usuarios\Services\UserService;
use Src\Modules\Usuarios\Domain\IUserRepository;
use Src\Modules\Usuarios\Http\Controllers\AdminController;
use Src\Modules\Usuarios\Http\Controllers\ConfigController;
use Src\Modules\Usuarios\Infrastructure\AuditoriaUser;
use Src\Modules\Usuarios\Infrastructure\UserRepository;

Container::set(IUserRepository::class, static function () {
    return new AuditoriaUser(
        new UserRepository(Container::get(Database::class)),
        Container::get(IAuditoriaService::class)
    );
});

Container::set(IUserService::class, static function () {
    return new UserService(Container::get(IUserRepository::class));
});

Container::set(AdminController::class, static function () {
    return new AdminController(Container::get(IUserService::class));
});

Container::set(ConfigController::class, static function () {
    return new ConfigController(Container::get(IUserService::class));
});
