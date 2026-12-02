<?php

declare(strict_types=1);

namespace Src\Core;

use Throwable;

/**
 * Log da aplicação em logs/app.log, uma linha por evento:
 *
 *   [2026-12-02 14:15:26] ERROR: <contexto> | Classe: mensagem em arquivo:linha | causa: ... {req=ab12cd34 POST /login}
 *
 * O trecho {req=...} é o código da requisição: todas as linhas da mesma requisição têm o mesmo código
 * (`grep ab12cd34 logs/app.log`). Ele existe só para quem desenvolve: nunca é mostrado ao usuário.
 *
 * Nunca registre senha, token, código de recuperação ou e-mail do usuário: o log é texto puro.
 */
class Logger
{
    private const MAX_CAUSAS = 3;

    private static ?string $arquivo = null;
    private static ?string $codigoDaRequisicao = null;

    /** Só para testes: aponta o log para outro arquivo (null volta ao padrão). */
    public static function definirArquivo(?string $caminho): void
    {
        self::$arquivo = $caminho;
    }

    public static function info(string $message): void
    {
        self::write('INFO', $message);
    }

    public static function warning(string $message): void
    {
        self::write('WARNING', $message);
    }

    public static function error(string $message): void
    {
        self::write('ERROR', $message);
    }

    /**
     * Registra uma exceção com o que precisa para achar o lugar: onde aconteceu (contexto), a classe,
     * a mensagem, arquivo:linha e as causas encadeadas (ex.: o PDOException por trás de um RuntimeException).
     */
    public static function exception(Throwable $e, string $contexto): void
    {
        $partes = [$contexto, self::descrever($e)];

        $causa = $e->getPrevious();
        for ($i = 0; $causa !== null && $i < self::MAX_CAUSAS; $i++) {
            $partes[] = 'causa: ' . self::descrever($causa);
            $causa = $causa->getPrevious();
        }

        self::write('ERROR', implode(' | ', $partes));
    }

    /** Código curto desta requisição, igual em todas as linhas do log e na página de erro. */
    public static function codigoDaRequisicao(): string
    {
        return self::$codigoDaRequisicao ??= bin2hex(random_bytes(4));
    }

    private static function descrever(Throwable $e): string
    {
        $onde = self::caminhoRelativo($e->getFile()) . ':' . $e->getLine();

        return $e::class . ': ' . $e->getMessage() . ' em ' . $onde;
    }

    private static function caminhoRelativo(string $caminho): string
    {
        $raiz = str_replace('\\', '/', dirname(__DIR__, 2)) . '/';

        return str_replace($raiz, '', str_replace('\\', '/', $caminho));
    }

    private static function write(string $level, string $message): void
    {
        $arquivo = self::$arquivo ?? dirname(__DIR__, 2) . '/logs/app.log';
        $dir = dirname($arquivo);
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $texto = self::umaLinha($message);
        $linha = sprintf('[%s] %s: %s%s', date('Y-m-d H:i:s'), $level, $texto, self::contexto()) . PHP_EOL;

        if (@file_put_contents($arquivo, $linha, FILE_APPEND | LOCK_EX) === false) {
            // Sem permissão/disco cheio: não perde o erro, manda para o log do PHP.
            error_log('[Logger] não consegui gravar em ' . $arquivo . ': ' . trim($linha));
        }
    }

    /** Mensagem de erro pode ter quebra de linha (SQL, entrada do usuário): uma linha só, para não forjar entradas. */
    private static function umaLinha(string $texto): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $texto));
    }

    private static function contexto(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? null;
        if (! is_string($uri)) {
            return '';
        }

        $caminho = (string) parse_url($uri, PHP_URL_PATH);
        $metodo = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : '-';

        return sprintf(' {req=%s %s %s}', self::codigoDaRequisicao(), $metodo, self::umaLinha($caminho));
    }
}
