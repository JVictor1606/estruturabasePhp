<?php

declare(strict_types=1);

namespace Src\Shared\Http\Controllers;

use Src\Shared\Support\Url;
use Src\Shared\Support\View;

class ErrorController extends SharedController
{
    public static function notFound(): string
    {
        $content = View::render('Errors/404', [
            'baseUrl' => Url::path('/'),
        ]);

        return parent::getPage('404 - Página não encontrada', $content, [
            'showSidebar' => false,
            'bodyClass' => 'error-404',
        ]);
    }

    /** Página mostrada quando uma exceção não foi tratada. Nada técnico aparece: a causa fica só no log. */
    public static function serverError(): string
    {
        $content = View::render('Errors/500', [
            'baseUrl' => Url::path('/'),
        ]);

        return parent::getPage('500 - Erro inesperado', $content, [
            'showSidebar' => false,
            'bodyClass' => 'error-500',
        ]);
    }
}
