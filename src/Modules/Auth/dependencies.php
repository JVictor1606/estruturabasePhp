<?php

declare(strict_types=1);

use Src\Core\Container;
use Src\Core\RateLimiting;
use Src\Modules\Auth\Services\AuthService;
use Src\Modules\Auth\Services\IAuthService;
use Src\Modules\Auth\Services\IRecuperacaoSenhaService;
use Src\Modules\Auth\Services\RecuperacaoSenhaService;
use Src\Modules\Auth\Http\Controllers\LoginController;
use Src\Modules\Auth\Http\Middleware\AdminMiddleware;
use Src\Modules\Auth\Http\Middleware\AuthMiddleware;
use Src\Modules\Auth\Http\Middleware\GuestMiddleware;
use Src\Modules\Auth\Http\Middleware\LoginRateLimitingMiddleware;
use Src\Modules\Auth\Infrastructure\ArquivoEmailSender;
use Src\Modules\Auth\Infrastructure\HttpEmailSender;
use Src\Modules\Auth\Infrastructure\IEmailSender;
use Src\Modules\Usuarios\Services\IUserService;
use Src\Modules\Usuarios\Domain\IUserRepository;

// EMAIL_DRIVER=arquivo grava os e-mails em EMAIL_ARQUIVO (dev/testes). Qualquer outro valor envia de verdade.
Container::set(IEmailSender::class, static function () {
    if (($_ENV['EMAIL_DRIVER'] ?? 'http') === 'arquivo') {
        $padrao = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'emails-dev.jsonl';

        return new ArquivoEmailSender($_ENV['EMAIL_ARQUIVO'] ?? $padrao);
    }

    return new HttpEmailSender();
});

Container::set(IAuthService::class, static function () {
    return new AuthService(Container::get(IUserRepository::class));
});

Container::set(IRecuperacaoSenhaService::class, static function () {
    return new RecuperacaoSenhaService(
        Container::get(IUserRepository::class),
        Container::get(IEmailSender::class),
    );
});

Container::set(AuthMiddleware::class, static function () {
    return new AuthMiddleware(Container::get(IAuthService::class));
});

Container::set(AdminMiddleware::class, static function () {
    return new AdminMiddleware(Container::get(IAuthService::class));
});

Container::set(GuestMiddleware::class, static function () {
    return new GuestMiddleware(Container::get(IAuthService::class));
});

Container::set(LoginRateLimitingMiddleware::class, static function () {
    return new LoginRateLimitingMiddleware(Container::get(RateLimiting::class));
});

Container::set(LoginController::class, static function () {
    return new LoginController(
        Container::get(IAuthService::class),
        Container::get(IUserService::class),
        Container::get(IRecuperacaoSenhaService::class),
        Container::get(RateLimiting::class),
    );
});
