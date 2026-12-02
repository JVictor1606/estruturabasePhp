<?php

declare(strict_types=1);

namespace Src\Modules\Auth\Infrastructure;

use Src\Core\Logger;
use RuntimeException;

class HttpEmailSender implements IEmailSender
{
    private const URL = 'https://api.email.ati.ma.gov.br/api/mensagens/enviar';
    private const TIMEOUT_SEGUNDOS = 5;
    private const MAX_CORPO_NO_LOG = 300;

    public function __construct(private readonly string $url = self::URL)
    {
    }

    public function send(string $destinatario, string $assunto, string $corpoHtml): void
    {
        $payload = json_encode([
            'destinatarios' => [$destinatario],
            'assunto' => $assunto,
            'corpo' => $corpoHtml,
        ]);

        $ch = curl_init();

        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::TIMEOUT_SEGUNDOS);
        curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type:application/json',
            'Authorization: Bearer ' . $_ENV['CHAVE_EMAIL'],
        ]);
        curl_setopt($ch, CURLOPT_URL, $this->url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $retorno = curl_exec($ch);
        $erro = $retorno === false ? curl_error($ch) : null;
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($retorno === false) {
            Logger::error('Falha na conexão com o serviço de email: ' . $erro);
            throw new RuntimeException('Falha ao conectar com o serviço de email.');
        }

        // Conectou, mas o provedor recusou (chave inválida, limite, erro dele): não pode contar como enviado.
        if ($status >= 400) {
            $corpo = $this->corpoParaLog((string) $retorno);
            Logger::error(sprintf('Serviço de email respondeu HTTP %d: %s', $status, $corpo));
            throw new RuntimeException('O serviço de email recusou o envio.');
        }
    }

    /** A resposta de erro do provedor pode repetir o destinatário: mascara e-mails e limita o tamanho. */
    private function corpoParaLog(string $corpo): string
    {
        $semEmails = (string) preg_replace('/[\w.+-]+@[\w.-]+/', '***@***', $corpo);

        return mb_substr(trim($semEmails), 0, self::MAX_CORPO_NO_LOG);
    }
}
