<?php

declare(strict_types=1);

namespace Src\Core;

use Src\Shared\Http\Controllers\ErrorController;
use Throwable;

/**
 * Rede de segurança: o que nenhum controller tratou também vai para o log.
 *
 * Regra: erro técnico não aparece para o usuário. Quem desenvolve lê no log.
 *
 * - exceção não tratada  → log com classe, mensagem, arquivo:linha e causas; o usuário vê só uma página genérica;
 * - aviso/notice/deprecated do PHP → log como WARNING; se aparece na tela ou não é decisão do display_errors
 *   do php.ini (ligado no desenvolvimento, DESLIGADO no servidor: não é forçado aqui);
 * - erro fatal (memória, parse...) → log no encerramento do script.
 */
final class ErrorHandler
{
    private const NIVEIS_DE_AVISO = E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE
        | E_DEPRECATED | E_USER_DEPRECATED;
    private const NIVEIS_FATAIS = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];

    public static function registrar(): void
    {
        set_exception_handler(static function (Throwable $e): void {
            http_response_code(500);
            echo self::tratar($e);
        });

        set_error_handler([self::class, 'tratarErroDoPhp']);
        register_shutdown_function([self::class, 'tratarErroFatal']);
    }

    /**
     * Registra a exceção e devolve o HTML da página de erro. Se até a página falhar (o erro pode estar
     * justamente no layout ou no banco), devolve um HTML mínimo em vez de falhar de novo.
     *
     * @param (callable(): string)|null $renderizar
     */
    public static function tratar(Throwable $e, ?callable $renderizar = null): string
    {
        Logger::exception($e, 'Exceção não tratada');

        try {
            return ($renderizar ?? [ErrorController::class, 'serverError'])();
        } catch (Throwable $falha) {
            Logger::exception($falha, 'Falha ao montar a página de erro');

            return self::paginaMinima();
        }
    }

    /** Devolve false para o PHP continuar com o tratamento padrão (exibir/gravar conforme o php.ini). */
    public static function tratarErroDoPhp(int $nivel, string $mensagem, string $arquivo, int $linha): bool
    {
        if ((error_reporting() & $nivel) === 0 || ($nivel & self::NIVEIS_DE_AVISO) === 0) {
            return false;
        }

        Logger::warning(sprintf(
            'Aviso do PHP (nível %d): %s em %s:%d',
            $nivel,
            $mensagem,
            self::relativo($arquivo),
            $linha
        ));

        return false;
    }

    public static function tratarErroFatal(): void
    {
        $erro = error_get_last();
        if ($erro === null || ! in_array($erro['type'], self::NIVEIS_FATAIS, true)) {
            return;
        }

        Logger::error(sprintf(
            'Erro fatal do PHP: %s em %s:%d',
            $erro['message'],
            self::relativo($erro['file']),
            $erro['line']
        ));
    }

    private static function relativo(string $caminho): string
    {
        $raiz = str_replace('\\', '/', dirname(__DIR__, 2)) . '/';

        return str_replace($raiz, '', str_replace('\\', '/', $caminho));
    }

    private static function paginaMinima(): string
    {
        return '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="utf-8"><title>Erro</title></head><body>'
            . '<h1>Ocorreu um erro inesperado</h1>'
            . '<p>Tente novamente em instantes. Se o problema continuar, avise o suporte.</p>'
            . '</body></html>';
    }
}
