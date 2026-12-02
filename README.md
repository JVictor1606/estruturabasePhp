# Base PHP — Monolito Modular para Equipes

Projeto base em PHP puro, organizado como **monolito modular**: um único sistema, dividido em módulos
independentes (`Auth`, `Usuarios`, `Exemplo`...). Cada pessoa trabalha no seu módulo, o que reduz conflito
de merge e deixa claro de quem é cada parte.

> Regras de código, tema, segurança e testes: [`CLAUDE.md`](CLAUDE.md). Linha de comando: [`docs/comandos.md`](docs/comandos.md).

---

## Arquitetura

```
estruturabaseMvcPhp/
├── public/                   Ponto de entrada (index.php), css, js, imagens
├── bin/sgc.php               Ferramentas de linha de comando (atalho: .\sgc no Windows)
├── src/
│   ├── Core/                 Framework: Router, Container, Database, Csrf, Request, Session, RateLimiting...
│   ├── Shared/               Comum às telas: View, Url, Toast, Enums, layout (Views/Shared), página 404
│   ├── Modules/<Modulo>/     UM módulo = UMA responsabilidade de negócio
│   │   ├── Domain/             Entidades, Value Objects, Enums, Exceptions, interfaces de repositório
│   │   ├── Dto/                Dados de entrada dos casos de uso
│   │   ├── Services/           Casos de uso (+ interface)
│   │   ├── Infrastructure/     Banco, e-mail, auditoria
│   │   ├── Http/               Controllers, Requests, Middleware
│   │   ├── Views/<Modulo>/     Telas
│   │   ├── routes.php          Rotas do módulo (carregadas sozinhas)
│   │   └── dependencies.php    Ligações do Container do módulo (carregadas sozinhas)
│   ├── Console/              Código do sgc (migrations, gerador de módulo, cópia MariaDB)
│   ├── database/             base.sql (schema de partida) e Migrations/
│   ├── bootstrap.php         Carrega as dependências de cada módulo
│   └── routes.php            Carrega as rotas de cada módulo
└── tests/                    Unit (sem banco), Integration (MySQL *_test + HTTP), Support
```

Módulos que já vêm prontos: `Auth` (login, sessão, recuperação de senha), `Usuarios`, `Auditoria`, `Home` e
`Exemplo` (modelo para copiar).

---

## Como criar um novo módulo

```
.\sgc modulo Produto --com-tabela
```

Isso copia `src/Modules/Exemplo/` para `src/Modules/Produto/` já com os nomes trocados e cria a migration
da tabela. Os arquivos de rotas e de dependências são descobertos sozinhos (`glob`): não há onde registrar.

Depois, à mão:

1. Troque os campos de exemplo (`titulo`, `descricao`) pelos do seu domínio (procure os `TODO`).
2. Ajuste rotas, views e a tabela.
3. Adicione o link no menu (`src/Shared/Views/Shared/sidebar.php`): é o único ponto compartilhado.
4. Escreva os testes.

Passo a passo completo, com código: [`docs/como-criar-modulo.md`](docs/como-criar-modulo.md).

---

## Trabalho em equipe

| Pessoa | Responsabilidade |
|--------|------------------|
| Dev A  | Módulo `Produto`: tudo dentro de `src/Modules/Produto/` |
| Dev B  | Módulo `Cliente`: tudo dentro de `src/Modules/Cliente/` |
| Dev C  | Módulo `Pedido`: tudo dentro de `src/Modules/Pedido/` |

Um módulo não toca nos arquivos do outro. Os pontos compartilhados (`Core/`, `Shared/`, `sidebar.php`,
`composer.json`, `phpunit.xml`, `base.sql`) mudam com aviso e revisão.

---

## Setup inicial

```bash
# 1. Clone o repositório
git clone <url-do-repo>

# 2. Dependências PHP e de front-end (Tailwind CSS)
composer install
npm install
npm run build

# 3. Configure o ambiente
cp .env.example .env
# Edite o .env com as credenciais do banco

# 4. Crie o banco a partir do schema base
mysql -u root -p < src/database/base.sql

# 5. Aponte o Apache para a pasta public/
# DocumentRoot: .../estruturabaseMvcPhp/public
```

---

## Qualidade e testes

```bash
composer test                       # unit + integration (a integração precisa do MySQL ligado)
composer test:unit                  # só os rápidos, sem banco

vendor/bin/phpstan analyse --memory-limit=1G --configuration=phpstan.neon   # análise estática
vendor/bin/phpcs --standard=phpcs.xml                                       # padrão PSR-12
vendor/bin/phpinsights analyse src                                          # métricas
```

---

## Variáveis de ambiente

| Variável        | Descrição |
|-----------------|-----------|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Conexão com o banco |
| `DB_NAME_TEST`  | Banco dos testes de integração (precisa terminar em `_test`; padrão `<DB_NAME>_test`) |
| `EMAIL_DRIVER`  | `http` envia e-mail de verdade; `arquivo` grava em `EMAIL_ARQUIVO` (use no desenvolvimento) |
| `CHAVE_EMAIL`   | Chave do serviço de envio de e-mail |

---

## Leia mais

- [`CLAUDE.md`](CLAUDE.md): guia do projeto (estrutura, camadas, tema, segurança, testes)
- [`docs/comandos.md`](docs/comandos.md): como usar o `sgc` (migrations, módulo, MariaDB)
- [`docs/como-criar-modulo.md`](docs/como-criar-modulo.md): módulo novo, passo a passo
- [`docs/arquitetura.md`](docs/arquitetura.md): decisões de arquitetura
- [`docs/boas-praticas.md`](docs/boas-praticas.md): convenções do projeto
