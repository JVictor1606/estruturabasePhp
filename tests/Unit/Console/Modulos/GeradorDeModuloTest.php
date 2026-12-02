<?php

declare(strict_types=1);

namespace Tests\Unit\Console\Modulos;

use DateTimeImmutable;
use FilesystemIterator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Src\Console\Modulos\GeradorDeModulo;
use Tests\Support\UsaPastaTemporaria;

#[CoversClass(GeradorDeModulo::class)]
final class GeradorDeModuloTest extends TestCase
{
    use UsaPastaTemporaria;

    private string $raizReal;

    /** @var list<string> arquivos do módulo modelo copiados para o projeto de mentira */
    private array $arquivosDoModelo = [];

    protected function setUp(): void
    {
        $this->raizReal = dirname(__DIR__, 4);
        $this->criarPasta();

        // Projeto de mentira: só o módulo modelo (Exemplo), copiado do projeto de verdade.
        $this->arquivosDoModelo = $this->listarArquivos($this->raizReal . '/' . GeradorDeModulo::PASTA_DO_MODELO);
        foreach ($this->arquivosDoModelo as $arquivo) {
            $this->escrever($arquivo, (string) file_get_contents($this->raizReal . '/' . $arquivo));
        }
    }

    protected function tearDown(): void
    {
        $this->apagarPasta();
    }

    private function gerador(): GeradorDeModulo
    {
        return new GeradorDeModulo($this->pasta, static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-25 10:35:00'));
    }

    /** @return list<string> caminhos relativos à raiz do projeto */
    private function listarArquivos(string $pasta): array
    {
        $raiz = str_replace('\\', '/', $this->raizReal);
        $achados = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS)) as $item) {
            if ($item->isFile()) {
                $achados[] = substr(str_replace('\\', '/', $item->getPathname()), strlen($raiz) + 1);
            }
        }
        sort($achados);

        return $achados;
    }

    /** @return list<string> */
    private function novosArquivos(): array
    {
        return array_values(array_filter(
            $this->arquivosCriados(),
            fn (string $caminho): bool => ! in_array($caminho, $this->arquivosDoModelo, true)
        ));
    }

    public function testGeraUmArquivoParaCadaPecaDoModelo(): void
    {
        $criados = $this->gerador()->gerar('Produto');

        $this->assertNotEmpty($this->arquivosDoModelo);
        $this->assertCount(count($this->arquivosDoModelo), $criados);
        $this->assertContains('src/Modules/Produto/Http/Controllers/ProdutoController.php', $criados);
        $this->assertContains('src/Modules/Produto/Domain/Produto.php', $criados);
        $this->assertContains('src/Modules/Produto/Services/IProdutoService.php', $criados);
        $this->assertContains('src/Modules/Produto/routes.php', $criados);
        $this->assertContains('src/Modules/Produto/dependencies.php', $criados);
        $this->assertContains('src/Modules/Produto/Views/Produto/index.php', $criados);
        $this->assertContains('src/Modules/Produto/Dto/CriarProdutoDto.php', $criados);
        $this->assertEqualsCanonicalizing($criados, $this->novosArquivos(), 'A lista devolvida deve ser exatamente o que foi gravado.');
    }

    public function testTudoFicaDentroDeUmaUnicaPastaDoModulo(): void
    {
        $criados = $this->gerador()->gerar('Produto');

        foreach ($criados as $caminho) {
            $this->assertStringStartsWith('src/Modules/Produto/', $caminho);
        }
    }

    public function testNenhumTextoDoModeloSobraNosArquivosGerados(): void
    {
        $this->gerador()->gerar('Produto');

        foreach ($this->novosArquivos() as $caminho) {
            $conteudo = (string) file_get_contents($this->pasta . '/' . $caminho);
            $this->assertStringNotContainsStringIgnoringCase('exemplo', $conteudo, "Sobrou 'Exemplo' em {$caminho}");
            $this->assertStringNotContainsStringIgnoringCase('exemplo', $caminho);
        }
    }

    public function testClassesGanhamONomeNovoENamespaceCorreto(): void
    {
        $this->gerador()->gerar('Produto');
        $controller = (string) file_get_contents($this->pasta . '/src/Modules/Produto/Http/Controllers/ProdutoController.php');

        $this->assertStringContainsString('class ProdutoController', $controller);
        $this->assertStringContainsString('namespace Src\Modules\Produto\Http\Controllers;', $controller);
        $this->assertStringContainsString('Src\Modules\Produto\Services\IProdutoService', $controller);
    }

    public function testRotasEUrlsUsamONomeEmMinusculas(): void
    {
        $this->gerador()->gerar('Produto');
        $rotas = (string) file_get_contents($this->pasta . '/src/Modules/Produto/routes.php');

        $this->assertStringContainsString("'/produto'", $rotas);
        $this->assertStringContainsString("'/produto/criar'", $rotas);
    }

    public function testNomeComPalavrasUsaUnderlineEmUrlsETabelas(): void
    {
        $criados = $this->gerador()->gerar('ControleDeEstoque');

        $this->assertContains('src/Modules/ControleDeEstoque/Http/Controllers/ControleDeEstoqueController.php', $criados);
        $repositorio = (string) file_get_contents($this->pasta . '/src/Modules/ControleDeEstoque/Infrastructure/ControleDeEstoqueRepository.php');
        $this->assertStringContainsString('tb_controle_de_estoque', $repositorio);
        $rotas = (string) file_get_contents($this->pasta . '/src/Modules/ControleDeEstoque/routes.php');
        $this->assertStringContainsString("'/controle_de_estoque'", $rotas);
    }

    public function testTodosOsArquivosPhpGeradosTemSintaxeValida(): void
    {
        $this->gerador()->gerar('Produto');

        foreach ($this->novosArquivos() as $caminho) {
            if (! str_ends_with($caminho, '.php')) {
                continue;
            }
            $saida = [];
            $codigo = 0;
            exec('"' . PHP_BINARY . '" -l ' . escapeshellarg($this->pasta . '/' . $caminho) . ' 2>&1', $saida, $codigo);
            $this->assertSame(0, $codigo, "Sintaxe inválida em {$caminho}: " . implode(' ', $saida));
        }
    }

    #[DataProvider('nomesInvalidos')]
    public function testRejeitaNomeInvalido(string $nome): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->gerador()->gerar($nome);
    }

    /** @return array<string, array{string}> */
    public static function nomesInvalidos(): array
    {
        return [
            'minuscula' => ['produto'],
            'vazio' => [''],
            'com hifen' => ['Produto-Novo'],
            'com espaco' => ['Meu Produto'],
            'subindo pasta' => ['../Hack'],
            'com barra' => ['A/B'],
            'comeca com numero' => ['1Produto'],
            'o proprio modelo' => ['Exemplo'],
            'sigla toda maiuscula' => ['PDF'],
        ];
    }

    public function testRecusaQuandoJaExisteEEscreveNada(): void
    {
        $this->gerador()->gerar('Produto');
        $antes = $this->arquivosCriados();

        try {
            $this->gerador()->gerar('Produto');
            $this->fail('Deveria recusar um módulo que já existe.');
        } catch (RuntimeException) {
            $this->assertSame($antes, $this->arquivosCriados());
        }
    }

    public function testRecusaSeUmUnicoDestinoJaExisteSemCriarOsOutros(): void
    {
        $this->escrever('src/Modules/Produto/Domain/Produto.php', '<?php // do usuario');
        $antes = $this->arquivosCriados();

        try {
            $this->gerador()->gerar('Produto');
            $this->fail('Deveria recusar.');
        } catch (RuntimeException) {
            $this->assertSame($antes, $this->arquivosCriados());
            $this->assertSame('<?php // do usuario', file_get_contents($this->pasta . '/src/Modules/Produto/Domain/Produto.php'));
        }
    }

    public function testSimularListaMasNaoCriaNada(): void
    {
        $antes = $this->arquivosCriados();

        $lista = $this->gerador()->gerar('Produto', true, true);

        $this->assertNotEmpty($lista);
        $this->assertSame($antes, $this->arquivosCriados());
    }

    public function testComTabelaCriaAMigrationDeCreateTable(): void
    {
        $criados = $this->gerador()->gerar('Produto', true);

        $migration = 'src/database/Migrations/Produto/20261125_103500_criar_tabela_produto.sql';
        $this->assertContains($migration, $criados);
        $sql = (string) file_get_contents($this->pasta . '/' . $migration);
        $this->assertStringContainsString('CREATE TABLE tb_produto', $sql);
        $this->assertStringContainsString('`version`', $sql);
        $this->assertStringContainsString('utf8mb4_unicode_ci', $sql);

        // O cabeçalho (comentário) cita a collation do MySQL 8 só para avisar; o SQL executável não pode usá-la.
        $executavel = implode("\n", array_filter(explode("\n", $sql), static fn (string $linha): bool => ! str_starts_with(trim($linha), '--')));
        $this->assertStringNotContainsString('0900', $executavel);
    }

    public function testSemTabelaNaoCriaMigration(): void
    {
        $criados = $this->gerador()->gerar('Produto');

        foreach ($criados as $caminho) {
            $this->assertStringNotContainsString('Migrations', $caminho);
        }
    }

    public function testFalhaComMensagemClaraSeOModeloNaoExiste(): void
    {
        $this->apagarPasta();
        $this->criarPasta();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Módulo modelo não encontrado');

        $this->gerador()->gerar('Produto');
    }

    public function testNadaForaDaPastaDoModuloExemploPrecisaSerCopiado(): void
    {
        // Se alguém criar, fora de src/Modules/Exemplo/, um arquivo "Exemplo" que faz parte do modelo
        // (ex.: uma view compartilhada), o gerador não o copiaria. Este teste avisa.
        $achados = array_values(array_filter(
            $this->listarArquivos($this->raizReal . '/src'),
            static fn (string $caminho): bool => stripos($caminho, 'exemplo') !== false
                && ! str_starts_with($caminho, GeradorDeModulo::PASTA_DO_MODELO . '/')
                && ! str_starts_with($caminho, 'src/database/')
        ));

        $this->assertSame([], $achados, 'Arquivo "Exemplo" fora de ' . GeradorDeModulo::PASTA_DO_MODELO . ': o gerador não o copia.');
    }
}
