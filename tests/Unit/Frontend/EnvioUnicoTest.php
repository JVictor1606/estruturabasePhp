<?php

declare(strict_types=1);

namespace Tests\Unit\Frontend;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Guarda estática (sem navegador) do envio único dos formulários.
 * A lógica mora em public/js/utils/envio-unico.js e o layout só a carrega; ninguém a reimplementa por tela.
 */
#[CoversNothing]
final class EnvioUnicoTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../../../public/js/utils/envio-unico.js';
    private const LAYOUT = __DIR__ . '/../../../src/Shared/Views/Shared/index.php';

    private function script(): string
    {
        return (string) file_get_contents(self::SCRIPT);
    }

    public function testLayoutCarregaOScriptDeEnvioUnico(): void
    {
        $this->assertStringContainsString('js/utils/envio-unico.js', (string) file_get_contents(self::LAYOUT));
    }

    public function testLayoutNaoReimplementaODesabilitarBotoes(): void
    {
        $this->assertStringNotContainsString('btn.disabled = true', (string) file_get_contents(self::LAYOUT));
    }

    public function testNaoBloqueiaQuandoOEnvioFoiCancelado(): void
    {
        $this->assertStringContainsString('evento.defaultPrevented', $this->script());
    }

    public function testLiberaOsBotoesAoVoltarPeloNavegador(): void
    {
        $this->assertStringContainsString("'pageshow'", $this->script());
        $this->assertStringContainsString('evento.persisted', $this->script());
    }

    public function testSoMexeNosBotoesQueElePropriaDesabilitou(): void
    {
        $this->assertStringContainsString('data-envio-bloqueado', $this->script());
        $this->assertStringContainsString('if (botao.disabled) return;', $this->script());
    }

    public function testEscutaTodosOsFormulariosPeloDocumento(): void
    {
        $this->assertStringContainsString("document.addEventListener('submit'", $this->script());
    }
}
