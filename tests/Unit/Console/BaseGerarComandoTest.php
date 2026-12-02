<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Src\Console\Comando\BaseGerarComando;
use Src\Console\Migracoes\CatalogoDeMigracoes;
use Tests\Support\SaidaEmMemoria;
use Tests\Support\UsaPastaTemporaria;

#[CoversClass(BaseGerarComando::class)]
final class BaseGerarComandoTest extends TestCase
{
    use UsaPastaTemporaria;

    private const SAIDA = 'src/database/base_completo.sql';

    private SaidaEmMemoria $saida;

    protected function setUp(): void
    {
        $this->criarPasta();
        $this->saida = new SaidaEmMemoria();

        $this->escrever('src/database/base.sql', "CREATE TABLE tb_usuarios (id int);\n");
        // De propósito, a ordem de nome (data) é diferente da ordem das pastas: Pedido vem antes de Cliente.
        $this->escrever('src/database/Migrations/Cliente/20261126_080000_criar_tabela_cliente.sql', "CREATE TABLE tb_cliente (id int);\n");
        $this->escrever('src/database/Migrations/Pedido/20261125_103500_criar_tabela_pedido.sql', "CREATE TABLE tb_pedido (id int);\n");
    }

    protected function tearDown(): void
    {
        $this->apagarPasta();
    }

    private function comando(): BaseGerarComando
    {
        return new BaseGerarComando(
            $this->pasta,
            new CatalogoDeMigracoes($this->pasta . '/src/database/Migrations'),
            $this->saida,
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-25 10:35:00')
        );
    }

    private function gerado(string $caminho = self::SAIDA): string
    {
        return (string) file_get_contents($this->pasta . '/' . $caminho);
    }

    public function testJuntaOBaseSqlEAsMigrationsNaOrdemGlobalDeNome(): void
    {
        $codigo = $this->comando()->executar([], []);
        $sql = $this->gerado();

        $this->assertSame(0, $codigo);
        $base = strpos($sql, 'CREATE TABLE tb_usuarios');
        $pedido = strpos($sql, 'CREATE TABLE tb_pedido');
        $cliente = strpos($sql, 'CREATE TABLE tb_cliente');

        $this->assertNotFalse($base);
        $this->assertNotFalse($pedido);
        $this->assertNotFalse($cliente);
        $this->assertLessThan($pedido, $base, 'O base.sql vem primeiro.');
        $this->assertLessThan($cliente, $pedido, 'Pela data do nome, Pedido (25/11) vem antes de Cliente (26/11).');
    }

    public function testMarcaDeOndeVeioCadaPedaco(): void
    {
        $this->comando()->executar([], []);
        $sql = $this->gerado();

        $this->assertStringContainsString('-- >>> base.sql', $sql);
        $this->assertStringContainsString('-- >>> Migrations/Pedido/20261125_103500_criar_tabela_pedido.sql', $sql);
        $this->assertStringContainsString('-- >>> Migrations/Cliente/20261126_080000_criar_tabela_cliente.sql', $sql);
    }

    public function testCabecalhoDizQueEGeradoENaoDeveSerEditado(): void
    {
        $this->comando()->executar([], []);

        $primeiraLinha = explode("\n", $this->gerado())[0];
        $this->assertStringContainsString('Gerado por sgc base:gerar em 2026-11-25 10:35:00', $primeiraLinha);
        $this->assertStringContainsString('NÃO EDITE', $this->gerado());
    }

    public function testNaoAlteraOBaseSqlNemAsMigrations(): void
    {
        $antes = [];
        foreach (['src/database/base.sql', 'src/database/Migrations/Pedido/20261125_103500_criar_tabela_pedido.sql', 'src/database/Migrations/Cliente/20261126_080000_criar_tabela_cliente.sql'] as $arquivo) {
            $antes[$arquivo] = file_get_contents($this->pasta . '/' . $arquivo);
        }

        $this->comando()->executar([], []);

        foreach ($antes as $arquivo => $conteudo) {
            $this->assertSame($conteudo, file_get_contents($this->pasta . '/' . $arquivo), "{$arquivo} foi alterado.");
        }
    }

    public function testRodarDuasVezesDaOMesmoResultadoSemDuplicar(): void
    {
        $this->comando()->executar([], []);
        $primeira = $this->gerado();

        $this->comando()->executar([], []);

        $this->assertSame($primeira, $this->gerado());
        $this->assertSame(1, substr_count($this->gerado(), 'CREATE TABLE tb_pedido'));
    }

    public function testPulaMigrationVaziaEAvisa(): void
    {
        $this->escrever('src/database/Migrations/Produto/20261127_090000_vazia.sql', "-- ainda sem SQL\n");

        $this->comando()->executar([], []);

        $this->assertStringNotContainsString('20261127_090000_vazia.sql', $this->gerado());
        $this->assertStringContainsString('20261127_090000_vazia.sql', $this->saida->texto());
        $this->assertStringContainsString('vazia', $this->saida->texto());
    }

    public function testFimDeLinhaDoWindowsViraSempreLf(): void
    {
        $this->escrever('src/database/base.sql', "CREATE TABLE tb_usuarios (\r\n  id int\r\n);\r\n");

        $this->comando()->executar([], []);

        $this->assertStringNotContainsString("\r", $this->gerado());
    }

    public function testFuncionaSemNenhumaMigration(): void
    {
        unlink($this->pasta . '/src/database/Migrations/Pedido/20261125_103500_criar_tabela_pedido.sql');
        unlink($this->pasta . '/src/database/Migrations/Cliente/20261126_080000_criar_tabela_cliente.sql');

        $codigo = $this->comando()->executar([], []);

        $this->assertSame(0, $codigo);
        $this->assertStringContainsString('CREATE TABLE tb_usuarios', $this->gerado());
        $this->assertStringContainsString('0 migration', $this->saida->texto());
    }

    public function testSaidaPersonalizada(): void
    {
        $this->comando()->executar([], ['saida' => 'src/database/instalacao/tudo.sql']);

        $this->assertContains('src/database/instalacao/tudo.sql', $this->arquivosCriados());
        $this->assertNotContains(self::SAIDA, $this->arquivosCriados());
    }

    public function testResumoDizQuantasMigrationsEntraramEOndeFoiGravado(): void
    {
        $this->comando()->executar([], []);

        $this->assertStringContainsString('2 migration', $this->saida->texto());
        $this->assertStringContainsString(self::SAIDA, $this->saida->texto());
    }

    #[DataProvider('saidasProibidas')]
    public function testRecusaSaidaQueCairiaEmCimaDeUmOriginalOuForaDoProjeto(string $saida): void
    {
        $antes = $this->arquivosCriados();

        try {
            $this->comando()->executar([], ['saida' => $saida]);
            $this->fail("Deveria recusar --saida={$saida}");
        } catch (InvalidArgumentException) {
            $this->assertSame($antes, $this->arquivosCriados());
            $this->assertSame("CREATE TABLE tb_usuarios (id int);\n", $this->gerado('src/database/base.sql'));
        }
    }

    /** @return array<string, array{string}> */
    public static function saidasProibidas(): array
    {
        return [
            'o proprio base.sql' => ['src/database/base.sql'],
            'o base.sql com ./' => ['./src/database/base.sql'],
            'dentro de Migrations' => ['src/database/Migrations/Novo/x.sql'],
            'subindo pasta' => ['../fora.sql'],
            'caminho absoluto' => ['C:/Windows/x.sql'],
            'nao e .sql' => ['src/database/saida.txt'],
            'vazia' => [''],
            'sem nome de arquivo' => ['src/database/'],
        ];
    }

    public function testNaoSobrescreveArquivoExistenteQueNaoFoiGeradoPorEle(): void
    {
        $this->escrever(self::SAIDA, "-- escrito a mao, nao apague\n");

        try {
            $this->comando()->executar([], []);
            $this->fail('Deveria recusar sobrescrever um arquivo que não é gerado.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('não foi gerado', $e->getMessage());
            $this->assertSame("-- escrito a mao, nao apague\n", $this->gerado());
        }
    }

    public function testSemBaseSqlExplicaOProblema(): void
    {
        unlink($this->pasta . '/src/database/base.sql');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('base.sql');

        $this->comando()->executar([], []);
    }

    public function testAvisaQueORecursoApagaTabelasQuandoOBaseTemDropOuUse(): void
    {
        $this->escrever('src/database/base.sql', "CREATE DATABASE IF NOT EXISTS meu_db;\nUSE meu_db;\nDROP TABLE IF EXISTS tb_usuarios;\nCREATE TABLE tb_usuarios (id int);\n");

        $this->comando()->executar([], []);

        $this->assertStringContainsString('ATENÇÃO', $this->saida->texto());
        $this->assertStringContainsString('DROP TABLE', $this->saida->texto());
        $this->assertStringContainsString('USE', $this->saida->texto());
    }

    public function testNaoAvisaDeDropQuandoNaoHa(): void
    {
        $this->comando()->executar([], []);

        $this->assertStringNotContainsString('ATENÇÃO', $this->saida->texto());
    }

    public function testDescricaoApresentaOComando(): void
    {
        $this->assertStringContainsString('base:gerar', $this->comando()->descricao());
    }
}
