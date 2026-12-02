<?php

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use PDOException;
use RuntimeException;
use Src\Console\Migracoes\CatalogoDeMigracoes;

/**
 * Prepara o banco usado pelos testes de integração.
 *
 * Regra de segurança: só opera em banco cujo nome termina em "_test".
 *
 * O schema é o src/database/base.sql (sem o CREATE DATABASE/USE, que apontam para o banco real) seguido
 * de TODAS as migrations, na ordem. Assim a tabela de um módulo novo existe nos testes só por ter a
 * migration, sem ninguém editar o base.sql. Antes de aplicar, o banco de teste é esvaziado por inteiro,
 * então rodar de novo nunca esbarra em "tabela já existe".
 *
 * Só a falta de conexão com o MySQL pula os testes (BancoIndisponivel). Erro de SQL no schema propaga e falha.
 */
final class TestDatabase
{
    private static bool $schemaAplicado = false;

    public static function nome(): string
    {
        // Idempotente: o bootstrap troca DB_NAME pelo nome de teste, então nome() pode ser chamado de novo.
        $base = $_ENV['DB_NAME_TEST'] ?? ($_ENV['DB_NAME'] ?? '');
        $nome = str_ends_with($base, '_test') ? $base : $base . '_test';

        if ($nome === '_test') {
            throw new RuntimeException('Defina DB_NAME no .env (ou DB_NAME_TEST) para os testes de integração.');
        }

        return $nome;
    }

    /** Cria o banco de teste (se faltar), aplica o schema uma vez por execução e devolve a conexão. */
    public static function preparar(): PDO
    {
        $nome = self::nome();

        try {
            $servidor = self::conectar();
        } catch (PDOException $e) {
            throw new BancoIndisponivel('MySQL indisponível para os testes de integração (confira as variáveis DB_* do .env): ' . $e->getMessage(), 0, $e);
        }
        $servidor->exec("CREATE DATABASE IF NOT EXISTS `{$nome}` DEFAULT CHARACTER SET utf8mb4");

        $pdo = self::conectar($nome);
        self::garantirBancoDeTeste($pdo);

        if (! self::$schemaAplicado) {
            self::apagarTodasAsTabelas($pdo);
            foreach (self::comandosDoSchema() as $comando) {
                $pdo->exec($comando);
            }
            self::$schemaAplicado = true;
        }

        return $pdo;
    }

    /** Esvazia as tabelas respeitando as chaves estrangeiras. */
    public static function limpar(PDO $pdo): void
    {
        self::garantirBancoDeTeste($pdo);

        // Todas as tabelas (inclusive as de módulos novos), menos a de perfis, que é dado fixo do schema.
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::tabelas($pdo) as $tabela) {
            if ($tabela !== 'tb_perfis') {
                $pdo->exec("TRUNCATE TABLE `{$tabela}`");
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private static function apagarTodasAsTabelas(PDO $pdo): void
    {
        self::garantirBancoDeTeste($pdo);

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::tabelas($pdo) as $tabela) {
            $pdo->exec("DROP TABLE IF EXISTS `{$tabela}`");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /** @return list<string> */
    private static function tabelas(PDO $pdo): array
    {
        return $pdo->query('SHOW FULL TABLES WHERE Table_type = \'BASE TABLE\'')->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function conectar(?string $banco = null): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $_ENV['DB_HOST'], $_ENV['DB_PORT']);
        if ($banco !== null) {
            $dsn .= ";dbname={$banco}";
        }

        return new PDO($dsn, $_ENV['DB_USER'], $_ENV['DB_PASS'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    private static function garantirBancoDeTeste(PDO $pdo): void
    {
        $atual = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

        if (! str_ends_with($atual, '_test')) {
            throw new RuntimeException("Operação destrutiva recusada: o banco '{$atual}' não termina em _test.");
        }
    }

    /** @return list<string> */
    private static function comandosDoSchema(): array
    {
        $raiz = __DIR__ . '/../../src/database';
        $comandos = self::comandosDe((string) file_get_contents($raiz . '/base.sql'));

        $pastaDeMigrations = $raiz . '/Migrations';
        foreach ((new CatalogoDeMigracoes($pastaDeMigrations))->todas() as $migracao) {
            if (! $migracao->vazia) {
                $comandos = array_merge($comandos, self::comandosDe((string) file_get_contents($pastaDeMigrations . '/' . $migracao->caminho)));
            }
        }

        return $comandos;
    }

    /** @return list<string> */
    private static function comandosDe(string $sql): array
    {
        $sql = str_replace("\r\n", "\n", $sql);
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);

        $comandos = [];
        foreach (explode(";\n", $sql) as $comando) {
            $comando = trim($comando);
            $ignorar = $comando === ''
                || str_starts_with($comando, 'CREATE DATABASE')
                || str_starts_with($comando, 'USE ');

            if (! $ignorar) {
                $comandos[] = $comando;
            }
        }

        return $comandos;
    }
}
