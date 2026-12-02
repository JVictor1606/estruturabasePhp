<?php

declare(strict_types=1);

namespace Src\Console\Comando;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Src\Console\Migracoes\CatalogoDeMigracoes;
use Src\Console\Saida;

/**
 * Junta o base.sql e todas as migrations num único .sql, para instalar o banco do zero.
 *
 * O arquivo gerado é derivado: o base.sql e as migrations nunca são alterados, e o próprio arquivo
 * gerado pode ser refeito quantas vezes for preciso (não acumula nada).
 */
final class BaseGerarComando implements IComando
{
    private const BASE = 'src/database/base.sql';
    private const PASTA_DE_MIGRATIONS = 'src/database/Migrations';
    private const SAIDA_PADRAO = 'src/database/base_completo.sql';
    private const MARCA_DE_GERADO = '-- Gerado por sgc base:gerar';

    /** @param Closure(): DateTimeImmutable $agora */
    public function __construct(
        private readonly string $raiz,
        private readonly CatalogoDeMigracoes $catalogo,
        private readonly Saida $saida,
        private readonly Closure $agora
    ) {
    }

    public function descricao(): string
    {
        return 'Junta o base.sql e as migrations num só arquivo:  base:gerar [--saida=arquivo.sql]';
    }

    public function executar(array $argumentos, array $opcoes): int
    {
        $opcao = $opcoes['saida'] ?? null;
        $saida = $this->validarSaida(is_string($opcao) ? $opcao : self::SAIDA_PADRAO);
        $this->recusarSeNaoForGerado($saida);

        $base = $this->lerBase();
        [$pedacos, $puladas] = $this->pedacosDasMigrations();

        $cabecalho = [
            self::MARCA_DE_GERADO . ' em ' . ($this->agora)()->format('Y-m-d H:i:s'),
            '-- Banco completo: base.sql + ' . count($pedacos) . ' migration(s). '
                . 'NÃO EDITE: altere o base.sql ou as migrations e gere de novo.',
            '-- ----------------------------------------------------------------------------',
        ];

        $partes = [implode("\n", $cabecalho), "-- >>> base.sql\n" . $base];
        foreach ($pedacos as $caminho => $sql) {
            $partes[] = "-- >>> Migrations/{$caminho}\n" . $sql;
        }

        $this->gravar($saida, implode("\n", $partes));

        foreach ($puladas as $caminho) {
            $this->saida->escrever("Pulada (vazia, ainda sem SQL): {$caminho}");
        }
        $this->saida->escrever('base.sql + ' . count($pedacos) . " migration(s) → {$saida}");
        $this->avisarDoQueORecursoFaz($base);
        $this->saida->escrever(
            'O base.sql e as migrations não foram alterados. '
            . 'Para o MariaDB, converta o resultado: mariadb:gerar ' . $saida
        );

        return 0;
    }

    /** O base.sql recria o banco do zero: quem rodar o resultado num banco com dados perde as tabelas. */
    private function avisarDoQueORecursoFaz(string $base): void
    {
        $perigos = [];
        if (preg_match('/^\s*DROP\s+TABLE/im', $base) === 1) {
            $perigos[] = 'DROP TABLE (apaga as tabelas que já existem)';
        }
        if (preg_match('/^\s*(USE\s|CREATE\s+DATABASE)/im', $base) === 1) {
            $perigos[] = 'USE/CREATE DATABASE (usa o banco pelo nome do arquivo)';
        }

        if ($perigos !== []) {
            $this->saida->escrever('ATENÇÃO: o resultado contém ' . implode(' e ', $perigos) . '.');
            $this->saida->escrever('Use só para instalar um banco novo; nunca num banco com dados.');
        }
    }

    private function lerBase(): string
    {
        $arquivo = $this->raiz . '/' . self::BASE;
        if (! is_file($arquivo)) {
            throw new InvalidArgumentException('Não achei o ' . self::BASE . '.');
        }

        return $this->normalizar((string) file_get_contents($arquivo));
    }

    /** @return array{0: array<string, string>, 1: list<string>} [caminho => sql] das migrations com SQL, e as vazias puladas */
    private function pedacosDasMigrations(): array
    {
        $pedacos = [];
        $puladas = [];
        foreach ($this->catalogo->todas() as $migracao) {
            if ($migracao->vazia) {
                $puladas[] = $migracao->caminho;
                continue;
            }
            $arquivo = $this->raiz . '/' . self::PASTA_DE_MIGRATIONS . '/' . $migracao->caminho;
            $pedacos[$migracao->caminho] = $this->normalizar((string) file_get_contents($arquivo));
        }

        return [$pedacos, $puladas];
    }

    /** Sempre LF, sem BOM e terminando em exatamente uma quebra de linha: o resultado não depende de quem gerou. */
    private function normalizar(string $sql): string
    {
        $semBom = preg_replace('/^\xEF\xBB\xBF/', '', $sql) ?? $sql;

        return rtrim(str_replace(["\r\n", "\r"], "\n", $semBom)) . "\n";
    }

    /** Caminho relativo ao projeto, .sql, que nunca cai em cima do base.sql nem de uma migration. */
    private function validarSaida(string $caminho): string
    {
        $limpo = trim(str_replace('\\', '/', $caminho));
        $limpo = trim((string) preg_replace('~^(\./)+~', '', $limpo), '/');

        if ($limpo === '' || preg_match('~(^|/)\.\.(/|$)~', $limpo) === 1 || preg_match('~^[A-Za-z]:~', $limpo) === 1) {
            throw new InvalidArgumentException("Saída inválida: \"{$caminho}\". Use um caminho dentro do projeto.");
        }
        if (strtolower(pathinfo($limpo, PATHINFO_EXTENSION)) !== 'sql') {
            throw new InvalidArgumentException("A saída precisa ser um arquivo .sql (recebi \"{$caminho}\").");
        }

        $minusculo = strtolower($limpo);
        if ($minusculo === self::BASE || str_starts_with($minusculo, strtolower(self::PASTA_DE_MIGRATIONS) . '/')) {
            throw new InvalidArgumentException(
                "A saída \"{$limpo}\" sobrescreveria um original (base.sql ou migration). "
                . 'Use outro, ex.: --saida=' . self::SAIDA_PADRAO
            );
        }

        return $limpo;
    }

    private function recusarSeNaoForGerado(string $saida): void
    {
        $arquivo = $this->raiz . '/' . $saida;
        if (! is_file($arquivo)) {
            return;
        }

        $inicio = (string) file_get_contents($arquivo, false, null, 0, strlen(self::MARCA_DE_GERADO));
        if ($inicio !== self::MARCA_DE_GERADO) {
            throw new InvalidArgumentException(
                "\"{$saida}\" já existe e não foi gerado por este comando; não vou sobrescrevê-lo. "
                . 'Apague-o ou use --saida=...'
            );
        }
    }

    private function gravar(string $saida, string $conteudo): void
    {
        $arquivo = $this->raiz . '/' . $saida;
        if (! is_dir(dirname($arquivo)) && ! mkdir(dirname($arquivo), 0777, true) && ! is_dir(dirname($arquivo))) {
            throw new InvalidArgumentException("Não consegui criar a pasta de {$saida}.");
        }
        file_put_contents($arquivo, $conteudo);
    }
}
