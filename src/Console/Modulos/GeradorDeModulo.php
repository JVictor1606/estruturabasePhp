<?php

declare(strict_types=1);

namespace Src\Console\Modulos;

use Closure;
use DateTimeImmutable;
use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Src\Console\Migracoes\GeradorDeMigracao;

/**
 * Cria um módulo novo copiando a pasta do módulo "Exemplo" e trocando os nomes.
 *
 * Usar o próprio Exemplo como modelo (em vez de textos-modelo separados) garante que o módulo
 * gerado sempre segue o mesmo padrão do código real. Como o módulo é uma pasta só, qualquer arquivo
 * novo dentro de src/Modules/Exemplo/ passa a ser copiado sem precisar mexer aqui.
 */
final class GeradorDeModulo
{
    public const PASTA_DO_MODELO = 'src/Modules/Exemplo';

    private const PASTA_DE_MIGRATIONS = 'src/database/Migrations';

    /** @param Closure(): DateTimeImmutable $agora */
    public function __construct(
        private readonly string $raiz,
        private readonly Closure $agora
    ) {
    }

    /**
     * @return list<string> caminhos (relativos à raiz) criados; com $simular, os que SERIAM criados
     */
    public function gerar(string $nome, bool $comTabela = false, bool $simular = false): array
    {
        $this->validar($nome);

        $snake = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $nome));
        $trocas = ['Exemplo' => $nome, 'exemplo' => $snake, 'EXEMPLO' => strtoupper($snake)];

        $arquivos = [];
        foreach ($this->arquivosDoModelo() as $modelo) {
            $conteudoDoModelo = (string) file_get_contents($this->raiz . '/' . $modelo);
            $arquivos[strtr($modelo, $trocas)] = strtr($conteudoDoModelo, $trocas);
        }

        $migracao = $comTabela ? $this->migracao($nome, $snake) : null;

        $this->recusarSeAlgumDestinoExiste(array_keys($arquivos), $migracao['caminho'] ?? null);

        if (! $simular) {
            foreach ($arquivos as $caminho => $conteudo) {
                $this->gravar($caminho, $conteudo);
            }
            if ($migracao !== null) {
                (new GeradorDeMigracao($this->raiz . '/' . self::PASTA_DE_MIGRATIONS, $this->agora))
                    ->criar($nome, 'criar_tabela_' . $snake, $migracao['sql']);
            }
        }

        return array_merge(array_keys($arquivos), $migracao === null ? [] : [$migracao['caminho']]);
    }

    /** @return list<string> caminhos (relativos à raiz) de todos os arquivos do módulo modelo */
    private function arquivosDoModelo(): array
    {
        $pasta = $this->raiz . '/' . self::PASTA_DO_MODELO;
        if (! is_dir($pasta)) {
            throw new RuntimeException('Módulo modelo não encontrado: ' . self::PASTA_DO_MODELO);
        }

        $arquivos = [];
        $itens = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($pasta, FilesystemIterator::SKIP_DOTS));
        foreach ($itens as $item) {
            if ($item->isFile()) {
                $arquivos[] = str_replace('\\', '/', substr($item->getPathname(), strlen($this->raiz) + 1));
            }
        }
        sort($arquivos);

        return $arquivos;
    }

    private function validar(string $nome): void
    {
        if ($nome === 'Exemplo') {
            throw new InvalidArgumentException('"Exemplo" é o modelo usado pelo gerador. Escolha outro nome.');
        }
        if (preg_match('/^[A-Z][a-z0-9]+(?:[A-Z][a-z0-9]+)*$/', $nome) !== 1) {
            throw new InvalidArgumentException(
                "Nome inválido: \"{$nome}\". Use PascalCase, só letras e números (ex.: Produto, ControleDeEstoque)."
            );
        }
    }

    /** @return array{caminho: string, sql: string} */
    private function migracao(string $nome, string $snake): array
    {
        $gerador = new GeradorDeMigracao($this->raiz . '/' . self::PASTA_DE_MIGRATIONS, $this->agora);
        $caminho = self::PASTA_DE_MIGRATIONS . '/' . $gerador->caminhoPara($nome, 'criar_tabela_' . $snake);

        // Mesmas colunas do modelo (tb_exemplo) e só recursos que MySQL e MariaDB aceitam.
        $sql = <<<SQL
CREATE TABLE tb_{$snake} (
  `id`         char(36) NOT NULL,
  `titulo`     varchar(150) NOT NULL,
  `descricao`  varchar(500) DEFAULT NULL,
  `status`     tinyint(1) DEFAULT 1,
  `version`    int unsigned NOT NULL DEFAULT 1,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SQL;

        return ['caminho' => $caminho, 'sql' => $sql];
    }

    /** @param list<string> $caminhos */
    private function recusarSeAlgumDestinoExiste(array $caminhos, ?string $migracao): void
    {
        $existentes = array_values(array_filter(
            $migracao === null ? $caminhos : array_merge($caminhos, [$migracao]),
            fn (string $caminho): bool => file_exists($this->raiz . '/' . $caminho)
        ));

        if ($existentes !== []) {
            throw new RuntimeException(
                "O módulo não foi criado porque estes arquivos já existem (não sobrescrevo nada):\n  - "
                . implode("\n  - ", $existentes)
            );
        }
    }

    private function gravar(string $caminho, string $conteudo): void
    {
        $destino = $this->raiz . '/' . $caminho;
        if (! is_dir(dirname($destino)) && ! mkdir(dirname($destino), 0777, true) && ! is_dir(dirname($destino))) {
            throw new RuntimeException("Não consegui criar a pasta de {$caminho}.");
        }
        file_put_contents($destino, $conteudo);
    }
}
