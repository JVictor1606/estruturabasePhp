<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use Exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Src\Core\Logger;
use Tests\Support\UsaPastaTemporaria;

#[CoversClass(Logger::class)]
final class LoggerTest extends TestCase
{
    use UsaPastaTemporaria;

    private string $arquivo;

    /** @var array<string, mixed> */
    private array $serverOriginal = [];

    protected function setUp(): void
    {
        $this->criarPasta();
        $this->arquivo = $this->pasta . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'app.log';
        Logger::definirArquivo($this->arquivo);
        $this->serverOriginal = $_SERVER;
        unset($_SERVER['REQUEST_URI'], $_SERVER['REQUEST_METHOD']);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverOriginal;
        Logger::definirArquivo(null);
        $this->apagarPasta();
    }

    /** @return list<string> */
    private function linhas(): array
    {
        return file($this->arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    }

    public function testGravaCadaNivelNaPropriaLinhaECriaAPastaSeFaltar(): void
    {
        Logger::info('a');
        Logger::warning('b');
        Logger::error('c');

        $linhas = $this->linhas();
        $this->assertCount(3, $linhas);
        $this->assertMatchesRegularExpression('/^\[\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\] INFO: a$/', $linhas[0]);
        $this->assertStringContainsString('WARNING: b', $linhas[1]);
        $this->assertStringContainsString('ERROR: c', $linhas[2]);
    }

    public function testExcecaoRegistraContextoClasseMensagemEOndeAconteceu(): void
    {
        Logger::exception(new RuntimeException('banco caiu'), 'Admin: criar usuário');

        $linha = $this->linhas()[0];
        $this->assertStringContainsString('ERROR: Admin: criar usuário | RuntimeException: banco caiu em ', $linha);
        $this->assertStringContainsString('tests/Unit/Core/LoggerTest.php:', $linha, 'arquivo:linha relativo ao projeto');
        $this->assertStringNotContainsString(str_replace('\\', '/', dirname(__DIR__, 3)) . '/', $linha, 'sem o caminho absoluto da máquina');
    }

    public function testExcecaoRegistraAsCausasEncadeadas(): void
    {
        $causa = new Exception('Access denied for user');
        $erro = new RuntimeException('Erro ao conectar ao banco de dados', 0, $causa);

        Logger::exception($erro, 'Conexão');

        $this->assertStringContainsString('| causa: Exception: Access denied for user em ', $this->linhas()[0]);
    }

    public function testMensagemComQuebraDeLinhaContinuaSendoUmaLinhaSo(): void
    {
        Logger::error("falhou\nERROR: linha forjada\r\nmais uma");

        $this->assertCount(1, $this->linhas());
        $this->assertStringContainsString('falhou ERROR: linha forjada mais uma', $this->linhas()[0]);
    }

    public function testNaRequisicaoAcrescentaMetodoECaminhoSemAQueryString(): void
    {
        $_SERVER['REQUEST_URI'] = '/admin/novo?token=segredo&email=a@b.com';
        $_SERVER['REQUEST_METHOD'] = 'POST';

        Logger::error('x');

        $linha = $this->linhas()[0];
        $this->assertMatchesRegularExpression('/\{req=[0-9a-f]{8} POST \/admin\/novo\}$/', $linha);
        $this->assertStringNotContainsString('segredo', $linha);
        $this->assertStringNotContainsString('a@b.com', $linha);
    }

    public function testMesmoCodigoDaRequisicaoEmTodasAsLinhas(): void
    {
        $_SERVER['REQUEST_URI'] = '/x';
        $_SERVER['REQUEST_METHOD'] = 'GET';

        Logger::error('um');
        Logger::warning('dois');

        $codigos = array_map(
            static fn (string $l): string => preg_match('/req=([0-9a-f]{8})/', $l, $m) === 1 ? $m[1] : '',
            $this->linhas()
        );
        $this->assertSame($codigos[0], $codigos[1]);
        $this->assertSame(Logger::codigoDaRequisicao(), $codigos[0], 'o código fica disponível para o log, não para a tela');
    }

    public function testForaDeUmaRequisicaoNaoAcrescentaContexto(): void
    {
        Logger::error('no console');

        $this->assertStringEndsWith('ERROR: no console', $this->linhas()[0]);
    }
}
