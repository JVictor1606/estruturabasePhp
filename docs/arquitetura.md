# Arquitetura do sistema — guia para quem está chegando

## Visão geral

O sistema é um **monolito modular**: um único projeto, uma única aplicação rodando, mas o código é dividido em
**módulos** (`Auth`, `Usuarios`, `Exemplo`...). Cada módulo cuida de uma responsabilidade de negócio e tem
dentro de si tudo o que precisa: regras, casos de uso, banco, telas e rotas.

Analogia: um prédio com andares. Cada módulo é um andar com a sua cozinha, o seu banheiro e a sua porta.
O prédio tem uma só portaria (o `public/index.php`) e encanamento comum (o `Core`). Quem mora num andar não
mexe no apartamento do outro; se precisar de algo, bate na porta (a interface pública do módulo).

A analogia falha num ponto: os módulos rodam **juntos, no mesmo processo e no mesmo banco**. Não são serviços
separados, então não há rede entre eles, mas também não há isolamento forçado. Quem garante a separação é a
disciplina das regras abaixo e a revisão de código.

Dentro de cada módulo, o fluxo é em camadas:

```
Requisição HTTP
      │
      ▼
   Router          → decide qual controller chamar
      │
      ▼
 Middleware        → verifica permissões antes do controller
      │
      ▼
 Controller        → recebe a requisição, chama o service, devolve a view
      │
      ▼
  Service          → regras de negócio do caso de uso
      │
      ▼
 Repository        → acessa o banco (por uma interface que mora no Domain)
      │
      ▼
   Domain          → entidades e regras do próprio objeto
```

---

## Estrutura de pastas

```
projeto/
├── public/                         Único diretório acessível pelo navegador
│   ├── index.php                   Ponto de entrada de toda requisição
│   ├── css/  js/  images/
├── bin/sgc.php                     Linha de comando (migrations, módulo, MariaDB)
├── tests/                          Unit, Integration, Support
└── src/
    ├── Core/                       Infraestrutura do framework (não mexa sem combinar)
    │   ├── Router.php  Container.php  Database.php  Transaction.php
    │   ├── Request.php  Validations.php  Csrf.php  Session.php  SecurityHeaders.php
    │   ├── RateLimiting.php  Auth.php  Logger.php  Storage.php  FileService.php
    │
    ├── Shared/                     Comum a todas as telas
    │   ├── Http/                   IMiddleware, SharedController (layout + menu), ErrorController
    │   ├── Support/                View, Url, Toast, helpers.php (csrf(), old(), flash())
    │   ├── Enums/  Exceptions/     HttpStatus, DomainException
    │   ├── Views/                  Layout (Shared/) e página 404 (Errors/)
    │   └── dependencies.php        Database e demais ligações compartilhadas
    │
    ├── Modules/                    Um módulo por pasta
    │   ├── Auth/                   Login, sessão, recuperação de senha, middlewares
    │   ├── Usuarios/               Cadastro e perfil de usuários
    │   ├── Auditoria/              Registro de quem fez o quê
    │   ├── Exemplo/                Modelo para copiar
    │   └── Home/                   Página inicial
    │       └── (dentro de cada módulo)
    │           ├── Domain/  Dto/  Services/  Infrastructure/
    │           ├── Http/ (Controllers, Requests, Middleware)
    │           ├── Views/<Modulo>/
    │           ├── routes.php  dependencies.php
    │
    ├── Console/                    Código do sgc
    ├── database/                   base.sql e Migrations/
    ├── bootstrap.php               Helpers + dependencies.php de cada módulo
    └── routes.php                  routes.php de cada módulo
```

---

## O ciclo de uma requisição

Exemplo: o usuário abre `GET /admin`.

```
1. public/index.php
   └── carrega .env e o autoload, inicia a sessão e envia os cabeçalhos de segurança
   └── require src/bootstrap.php   → registra as dependências de todos os módulos
   └── require src/routes.php      → registra as rotas de todos os módulos
   └── $router->run()

2. Router
   └── encontra a rota GET /admin (declarada em Modules/Usuarios/routes.php)
   └── roda os middlewares: [AuthMiddleware, AdminMiddleware]

3. AuthMiddleware::handle()    (Modules/Auth/Http/Middleware)
   └── sem sessão ativa → redireciona para /

4. AdminMiddleware::handle()
   └── não é ADMIN → redireciona para /home

5. AdminController::index()    (Modules/Usuarios/Http/Controllers)
   └── chama o IUserService
   └── View::render('Admin/index', [...])
   └── self::getPage('...', $content, [...])  → monta o layout completo

6. Router faz echo do HTML retornado
```

---

## Camada por camada

### Router: `src/Core/Router.php`

Cada módulo declara as suas rotas em `Modules/<Modulo>/routes.php`:

```php
$router->get('/admin', [AdminController::class, 'index'], [AuthMiddleware::class, AdminMiddleware::class]);
$router->post('/admin/salvar', [AdminController::class, 'salvar'], [AuthMiddleware::class, AdminMiddleware::class]);
```

Todo `POST` já passa por `Csrf::check()`. O `src/routes.php` carrega todos os `Modules/*/routes.php` por `glob`.

### Middleware: `Modules/Auth/Http/Middleware/`

Implementa `Src\Shared\Http\IMiddleware` (um método `handle(): void`). Se a condição falha, redireciona;
se passa, não faz nada e o fluxo segue. Os middlewares de autenticação ficam no módulo `Auth`; outros
módulos os usam citando a classe no `routes.php`.

### Controller: `Modules/<Modulo>/Http/Controllers/`

Fino: lê a entrada, valida com um `Request`, chama **um** service e escolhe a resposta.

```php
public function salvar(): never
{
    $validated = (new ExemploRequest($_POST))->redirectOnFail()->validated();
    $this->exemploService->create(CriarExemploDto::fromArray($validated));
    Toast::success('Registro criado!');
    Url::redirect('/exemplo');
}
```

Não faz SQL, não tem regra de negócio, não usa `new` de repositório.

### Request: `Modules/<Modulo>/Http/Requests/`

Declara as regras do formulário (`rules()`) e as mensagens (`messages()`). Estende `Src\Core\Request`.
`redirectOnFail()` volta para a tela com os erros e os valores antigos (`old()`).

### Service: `Modules/<Modulo>/Services/`

Orquestra o caso de uso. Recebe interfaces no construtor, lança exceções de domínio, abre `Transaction::run`
quando grava mais de uma coisa. Não conhece HTTP, sessão nem HTML.

### Domain: `Modules/<Modulo>/Domain/`

Entidades (`User`, `Exemplo`), Value Objects (`Senha`), Enums (`Perfil`, `Status`), exceções do módulo e
as **interfaces** dos repositórios. Não conhece banco nem framework.

### Infrastructure: `Modules/<Modulo>/Infrastructure/`

A parte "suja": SQL com `prepare`, envio de e-mail, auditoria. Implementa as interfaces do `Domain`.
`AuditoriaUser` e `AuditoriaExemplo` são *Decorators*: embrulham o repositório real e acrescentam auditoria
sem alterá-lo.

### View: `Modules/<Modulo>/Views/<Modulo>/`

Templates PHP. `View::render('Admin/index', $vars)` procura `Modules/*/Views/Admin/index.php`. O nome é
**global**, por isso a pasta da view tem o nome do módulo. O `{{placeholder}}` é escapado por padrão (veja a
seção de segurança do `CLAUDE.md`).

### Container: `src/Core/Container.php`

Guarda como montar cada objeto. `Container::set(Chave, fn)` registra; `Container::get(Chave)` devolve a
instância (criada uma vez e reaproveitada).

```php
Container::set(IUserService::class, static fn () => new UserService(Container::get(IUserRepository::class)));
```

Cada módulo registra o que é seu em `Modules/<Modulo>/dependencies.php`. O `src/bootstrap.php` carrega todos.

---

## Regras entre módulos

| De → Para | Pode? |
|---|---|
| Módulo → `Core` / `Shared` | Sim, livre |
| Módulo → outro módulo, **pela interface** (`I*Service`, `I*Repository`), exceção, enum, VO do `Domain`, middleware | Sim |
| Módulo → `Services`/`Infrastructure` **concretos** de outro módulo, ou SQL na tabela dele | **Não** |
| `Core` / `Shared` → `Modules` | Não (há duas exceções antigas, listadas em "Dívidas conhecidas" do `CLAUDE.md`) |

Por quê: se o módulo A usa a classe concreta do B, qualquer mudança no B quebra o A, e os dois passam a
andar juntos. Pela interface, o B pode mudar por dentro à vontade.

---

## Como adicionar um módulo

Use o gerador e depois adapte o conteúdo. Passo a passo em [`como-criar-modulo.md`](como-criar-modulo.md):

```
.\sgc modulo Produto --com-tabela
```

Não existe arquivo central para editar: o `glob` encontra o `dependencies.php` e o `routes.php` do módulo novo.
O único ponto compartilhado do dia a dia é o menu lateral (`Shared/Views/Shared/sidebar.php`).

---

## Quando este desenho vale a pena (e quando não)

| Ganho | Custo |
|---|---|
| Cada pessoa mexe numa pasta; menos conflito de merge | Mais pastas e arquivos por funcionalidade |
| Dá para ver de quem é cada parte | Regras entre módulos dependem de revisão (nada impede o `use` indevido) |
| Módulo grande pode virar serviço separado depois, se um dia precisar | Hoje o banco é compartilhado: separar de verdade exigiria também separar tabelas |

Para um sistema pequeno de uma pessoa só, camadas globais são mais simples. O modular compensa quando há várias
pessoas trabalhando em paralelo.

---

## Regras de ouro

1. Controller fino: sem regra de negócio, sem SQL.
2. Service depende de **interface**, nunca de `new Repository()`.
3. SQL só com `prepare`/`bindValue`.
4. Todo formulário `POST` leva `<?= csrf() ?>`.
5. Mensagem de erro de login e recuperação é genérica: nunca revela se o e-mail existe.
6. Mexa só no seu módulo; `Core` e `Shared` só com aviso e revisão.
7. Toda mudança tem teste (veja a seção 8 do `CLAUDE.md`).
