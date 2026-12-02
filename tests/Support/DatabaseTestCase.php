<?php

declare(strict_types=1);

namespace Tests\Support;

use Src\Core\Database;
use Src\Modules\Usuarios\Infrastructure\UserRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/** Base dos testes que precisam de MySQL: banco *_test limpo antes de cada teste. */
abstract class DatabaseTestCase extends TestCase
{
    protected static PDO $pdo;

    public static function setUpBeforeClass(): void
    {
        try {
            self::$pdo = TestDatabase::preparar();
        } catch (BancoIndisponivel $e) {
            // Só a falta de conexão pula. Erro de SQL no schema (base.sql ou migration) falha o teste, de propósito.
            self::markTestSkipped($e->getMessage());
        }
    }

    protected function setUp(): void
    {
        TestDatabase::limpar(self::$pdo);
    }

    protected function repositorio(): UserRepository
    {
        return new UserRepository(new Database());
    }
}
