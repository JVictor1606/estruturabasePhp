<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Auth;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Src\Core\Logger;
use Src\Modules\Auth\Infrastructure\HttpEmailSender;
use Tests\Support\UsaPastaTemporaria;

/** Fala com um servidor de mentira (localhost) para provar o que acontece quando o provedor responde erro. */
#[CoversClass(HttpEmailSender::class)]
final class HttpEmailSenderTest extends TestCase
{
    use UsaPastaTemporaria;

    /** @var resource|null */
    private $servidor = null;
    private int $porta = 0;
    private string $arquivoDeLog;
    private ?string $chaveOriginal = null;

    protected function setUp(): void
    {
        $this->criarPasta();
        $this->arquivoDeLog = $this->pasta . DIRECTORY_SEPARATOR . 'app.log';
        Logger::definirArquivo($this->arquivoDeLog);
        $this->chaveOriginal = $_ENV['CHAVE_EMAIL'] ?? null;
        $_ENV['CHAVE_EMAIL'] = 'chave-de-teste';

        $socket = stream_socket_server('tcp://127.0.0.1:0', $codigo, $mensagem);
        $this->porta = (int) explode(':', (string) stream_socket_get_name($socket, false))[1];
        fclose($socket);

        $this->servidor = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$this->porta}", __DIR__ . '/../../../Support/email_stub.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $this->pasta . '/srv.log', 'w'], 2 => ['redirect', 1]],
            $pipes
        );

        for ($i = 0; $i < 50; $i++) {
            $conexao = @fsockopen('127.0.0.1', $this->porta, $erroNumero, $erroTexto, 0.1);
            if ($conexao !== false) {
                fclose($conexao);

                return;
            }
            usleep(100_000);
        }
        $this->fail('O servidor de mentira do e-mail não subiu.');
    }

    protected function tearDown(): void
    {
        if (is_resource($this->servidor)) {
            proc_terminate($this->servidor);
            proc_close($this->servidor);
        }
        if ($this->chaveOriginal === null) {
            unset($_ENV['CHAVE_EMAIL']);
        } else {
            $_ENV['CHAVE_EMAIL'] = $this->chaveOriginal;
        }
        Logger::definirArquivo(null);
        $this->apagarPasta();
    }

    private function sender(int $status): HttpEmailSender
    {
        return new HttpEmailSender("http://127.0.0.1:{$this->porta}/enviar?status={$status}");
    }

    private function log(): string
    {
        return is_file($this->arquivoDeLog) ? (string) file_get_contents($this->arquivoDeLog) : '';
    }

    public function testRespostaDeSucessoNaoLancaNemRegistra(): void
    {
        $this->sender(200)->send('joao@exemplo.com', 'Assunto', '<p>oi</p>');

        $this->assertSame('', $this->log());
    }

    /** @return array<string, array{int}> */
    public static function statusDeErro(): array
    {
        return ['chave inválida' => [401], 'limite' => [429], 'erro do provedor' => [500], 'indisponível' => [503]];
    }

    #[DataProvider('statusDeErro')]
    public function testRespostaDeErroDoProvedorLancaEmVezDeContarComoEnviado(int $status): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('recusou o envio');

        $this->sender($status)->send('joao@exemplo.com', 'Assunto', '<p>oi</p>');
    }

    public function testRegistraOStatusSemVazarOEmailDoDestinatario(): void
    {
        try {
            $this->sender(401)->send('joao@exemplo.com', 'Assunto', '<p>oi</p>');
            $this->fail('Deveria lançar.');
        } catch (RuntimeException) {
            $this->assertStringContainsString('Serviço de email respondeu HTTP 401', $this->log());
            $this->assertStringContainsString('chave invalida', $this->log());
            $this->assertStringNotContainsString('joao@exemplo.com', $this->log(), 'e-mail não vai para o log');
            $this->assertStringContainsString('***@***', $this->log());
        }
    }
}
