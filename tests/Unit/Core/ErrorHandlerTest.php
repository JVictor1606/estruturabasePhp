<?php

declare(strict_types=1);

namespace Tests\Unit\Core;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Src\Core\ErrorHandler;
use Src\Core\Logger;
use Tests\Support\UsaPastaTemporaria;

#[CoversClass(ErrorHandler::class)]
final class ErrorHandlerTest extends TestCase
{
    use UsaPastaTemporaria;

    private string $arquivo;
    private int $nivelOriginal;

    protected function setUp(): void
    {
        $this->criarPasta();
        $this->arquivo = $this->pasta . DIRECTORY_SEPARATOR . 'app.log';
        Logger::definirArquivo($this->arquivo);
        $this->nivelOriginal = error_reporting();
    }

    protected function tearDown(): void
    {
        error_reporting($this->nivelOriginal);
        Logger::definirArquivo(null);
        $this->apagarPasta();
    }

    private function log(): string
    {
        return is_file($this->arquivo) ? (string) file_get_contents($this->arquivo) : '';
    }

    public function testExcecaoNaoTratadaVaiParaOLogComClasseMensagemEOnde(): void
    {
        ErrorHandler::tratar(new RuntimeException('tabela sumiu'), static fn (): string => '<p>erro</p>');

        $this->assertStringContainsString(
            'ERROR: Exceção não tratada | RuntimeException: tabela sumiu em tests/Unit/Core/ErrorHandlerTest.php:',
            $this->log()
        );
    }

    public function testDevolveAPaginaDeErroSemExporAMensagemDaExcecao(): void
    {
        $html = ErrorHandler::tratar(
            new RuntimeException('senha do banco: 123'),
            static fn (): string => throw new RuntimeException('sem layout neste teste')
        );

        $this->assertStringNotContainsString('senha do banco', $html);
        $this->assertStringNotContainsString('RuntimeException', $html);
        $this->assertStringNotContainsString(Logger::codigoDaRequisicao(), $html, 'nem o código interno aparece para o usuário');
    }

    public function testSeAPaginaDeErroFalharDevolveHtmlMinimoEAindaRegistra(): void
    {
        $html = ErrorHandler::tratar(
            new RuntimeException('original'),
            static fn (): string => throw new RuntimeException('layout quebrado')
        );

        $this->assertStringContainsString('Ocorreu um erro inesperado', $html);
        $this->assertStringContainsString('Falha ao montar a página de erro | RuntimeException: layout quebrado', $this->log());
        $this->assertStringContainsString('RuntimeException: original', $this->log());
    }

    public function testAvisoDoPhpVaiParaOLogEOPhpSegueComOTratamentoPadrao(): void
    {
        error_reporting(E_ALL);

        $continua = ErrorHandler::tratarErroDoPhp(E_WARNING, 'Undefined array key "x"', __FILE__, 42);

        $this->assertFalse($continua, 'false = o PHP continua com o tratamento padrão (php.ini decide a tela)');
        $this->assertStringContainsString('WARNING: Aviso do PHP', $this->log());
        $this->assertStringContainsString('Undefined array key "x" em tests/Unit/Core/ErrorHandlerTest.php:42', $this->log());
    }

    public function testNaoRegistraQuandoOErroEstaSilenciadoPeloErrorReporting(): void
    {
        error_reporting(0);

        ErrorHandler::tratarErroDoPhp(E_WARNING, 'silenciado com @', __FILE__, 1);

        $this->assertSame('', $this->log());
    }

    public function testNaoRegistraComoAvisoUmNivelQueNaoEAviso(): void
    {
        error_reporting(E_ALL);

        ErrorHandler::tratarErroDoPhp(E_USER_ERROR, 'isto nao e aviso', __FILE__, 1);

        $this->assertSame('', $this->log());
    }
}
