# Como criar um novo módulo

Um módulo é **uma pasta** em `src/Modules/<Nome>/` com tudo o que aquela parte do sistema precisa:
regras, casos de uso, banco, telas, rotas e ligações. O módulo `Exemplo` é o modelo.

Neste guia o módulo novo se chama `Produto`. Troque pelo nome do seu domínio (`Cliente`, `Pedido`...).

---

## O jeito curto: deixar o `sgc` copiar o `Exemplo`

```
.\sgc modulo Produto --com-tabela        # --dry-run só mostra o que criaria
```

Cria `src/Modules/Produto/` com os 16 arquivos já renomeados (namespace, classes, rotas, nome da tabela) e,
com `--com-tabela`, uma migration de `CREATE TABLE tb_produto`. O módulo já funciona: nada precisa ser
registrado (veja a seção "Registro automático"). O que sobra é adaptar o conteúdo:

1. Procure os `TODO` e troque os campos de exemplo (`titulo`, `descricao`) pelos do seu domínio.
2. Ajuste rotas, títulos e a tabela.
3. Adicione o link no menu (seção 9).
4. Escreva os testes.

Detalhes do comando: [`comandos.md`](comandos.md). O restante deste guia explica **cada peça**, para você
saber o que está adaptando.

---

## Estrutura do módulo

```
src/Modules/Produto/
├── Domain/
│   ├── Produto.php               Entidade (regras do próprio objeto)
│   ├── ProdutoException.php      Erros de domínio, com named constructors
│   └── IProdutoRepository.php    Contrato do repositório
├── Dto/
│   ├── CriarProdutoDto.php       Dados de entrada para criar
│   └── EditProdutoDto.php        Dados de entrada para editar
├── Services/
│   ├── IProdutoService.php       Contrato do caso de uso
│   └── ProdutoService.php        Casos de uso
├── Infrastructure/
│   ├── ProdutoRepository.php     SQL (PDO)
│   └── AuditoriaProduto.php      Decorator opcional: registra auditoria sem mexer no repositório
├── Http/
│   ├── Controllers/ProdutoController.php
│   └── Requests/ProdutoRequest.php
├── Views/Produto/                index.php, criar.php, editar.php
├── routes.php                    Rotas
└── dependencies.php              Ligações do Container
```

Namespace: `Src\Modules\Produto\<Pasta>`. Por exemplo `Src\Modules\Produto\Services\ProdutoService`.

---

## 1. Entidade e exceção: `Domain/`

A entidade guarda os dados e as regras do próprio objeto. Não conhece banco nem HTTP. O `id` é um UUID
gerado na própria entidade; `version` serve ao lock otimista (veja a seção 4).

```php
namespace Src\Modules\Produto\Domain;

class Produto
{
    public function __construct(
        string $titulo,
        ?string $descricao = null,
        ?bool $status = null,
        ?string $created_at = null,
        ?string $updated_at = null,
        ?string $id = null,
        int $version = 1
    ) { /* ... */ }

    public static function fromArray(array $data): self { /* ... */ }
    // getters
}
```

```php
namespace Src\Modules\Produto\Domain;

use Src\Shared\Exceptions\DomainException;

class ProdutoException extends DomainException
{
    public static function naoEncontrado(): self
    {
        return new self('Registro não encontrado.');
    }
    // erroCriar(), erroAtualizar(), erroDeletar(), conflitoDeEdicao()...
}
```

A interface do repositório fica no `Domain` porque é o domínio que define o que precisa; a implementação
com SQL fica em `Infrastructure`:

```php
interface IProdutoRepository
{
    public function create(Produto $produto): Produto;
    public function update(Produto $produto): Produto;
    public function delete(string $id): bool;
    public function getAll(): array;
    public function getById(string $id): ?Produto;
    public function count(): int;
}
```

## 2. DTOs: `Dto/`

Objetos simples e imutáveis que levam os dados do formulário até o service.

```php
final class CriarProdutoDto
{
    public function __construct(
        public readonly string $titulo,
        public readonly ?string $descricao,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(titulo: $data['titulo'], descricao: $data['descricao'] ?? null);
    }
}
```

## 3. Service: `Services/`

Orquestra o caso de uso. Recebe a **interface** do repositório. Não conhece HTTP, sessão nem HTML.

```php
class ProdutoService implements IProdutoService
{
    public function __construct(private IProdutoRepository $repository) {}

    public function create(CriarProdutoDto $dto): Produto
    {
        $agora = date('Y-m-d H:i:s');
        $novo = Produto::fromArray([
            'titulo' => $dto->titulo, 'descricao' => $dto->descricao,
            'status' => true, 'created_at' => $agora, 'updated_at' => $agora,
        ]);

        return Transaction::run(fn () => $this->repository->create($novo));
    }

    public function getById(string $id): Produto
    {
        return $this->repository->getById($id) ?? throw ProdutoException::naoEncontrado();
    }
    // update(), delete(), getAll(), count()
}
```

## 4. Repositório: `Infrastructure/`

Só SQL com `prepare`/`bindValue`, mapeando linha em entidade. Siga o `ExemploRepository`:

- `create()`: INSERT; `update()`: UPDATE com `WHERE id = :id AND version = :esperada` (lock otimista; se
  nenhuma linha mudou, lança `conflitoDeEdicao()`); `getAll()`/`getById()`: SELECT; `delete()`: DELETE.
- `AuditoriaProduto` (opcional) é um *Decorator* de `IProdutoRepository`: grava auditoria e delega ao
  repositório real. Sem ele, ligue o repositório direto no `dependencies.php`.

## 5. Validação do formulário: `Http/Requests/`

```php
class ProdutoRequest extends Request
{
    public function rules(): array
    {
        return [
            'id'        => ['nullable', 'string'],
            'titulo'    => ['required', 'string', 'min:3', 'max:150'],
            'descricao' => ['nullable', 'string', 'max:500'],
            'version'   => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return ['titulo.required' => 'O título é obrigatório.' /* ... */];
    }
}
```

**Regras disponíveis:** `required`, `nullable`, `string`, `numeric`, `integer`, `email`, `min:N`, `max:N`,
`regex:/padrão/`, `fileType:ext1,ext2`, `fileSize:KB`, `unique:tabela,coluna`, `exists:tabela,coluna`.

## 6. Controller: `Http/Controllers/`

Fino: valida, chama **um** service, escolhe a view ou o redirect.

```php
class ProdutoController extends SharedController
{
    public function __construct(private IProdutoService $produtoService) {}

    public function index(): string
    {
        $content = View::render('Produto/index', ['itens' => $this->produtoService->getAll() /* ... */]);

        return self::getPage('PRODUTO - LISTAGEM', $content, [
            'showSidebar' => true,
            'activePage'  => 'produto',
        ]);
    }
    // criar(), editar(), salvar(), atualizar(), deletar()
}
```

## 7. Rotas: `routes.php`

```php
use Src\Modules\Auth\Http\Middleware\AuthMiddleware;
use Src\Modules\Produto\Http\Controllers\ProdutoController;

$router->get('/produto', [ProdutoController::class, 'index'], [AuthMiddleware::class]);
$router->get('/produto/criar', [ProdutoController::class, 'criar'], [AuthMiddleware::class]);
$router->post('/produto/salvar', [ProdutoController::class, 'salvar'], [AuthMiddleware::class]);
// editar, atualizar, deletar...
```

Middlewares do módulo `Auth`: `AuthMiddleware` (exige login), `AdminMiddleware` (exige perfil ADMIN),
`GuestMiddleware` (só não autenticados). Todo `POST` já passa por `Csrf::check()`.

## 8. Ligações: `dependencies.php`

Interface → implementação. Ordem: repositório, service, controller.

```php
Container::set(IProdutoRepository::class, static function () {
    return new AuditoriaProduto(
        new ProdutoRepository(Container::get(Database::class)),
        Container::get(IAuditoriaService::class)
    );
});

Container::set(IProdutoService::class, static fn () => new ProdutoService(Container::get(IProdutoRepository::class)));

Container::set(ProdutoController::class, static fn () => new ProdutoController(Container::get(IProdutoService::class)));
```

## 9. Views e menu

Views em `Views/Produto/` (`index.php`, `criar.php`, `editar.php`), chamadas como `View::render('Produto/index', [...])`.
O nome da view é **global** entre os módulos, por isso use sempre a pasta com o nome do seu módulo.

Helpers nas views:

- `csrf()`: token CSRF oculto (obrigatório em todo `<form method="post">`)
- `old('campo')`: repovoa o campo após erro de validação
- `old_error('campo')`: mensagem de erro do campo
- `Url::path('/rota')`: URL com o caminho base correto

Visual: só tokens e componentes do tema (`btn`, `card`, `field-input`, `page-title`...). Nunca a paleta
crua. Veja a seção 6 do `CLAUDE.md`. Depois de usar classe nova, rode `npm run build`.

**Menu lateral**, o único ponto compartilhado. Em `src/Shared/Views/Shared/sidebar.php`:

```php
<li>
    <a href="<?= htmlspecialchars($urlProduto) ?>" class="<?= $activeProduto ? $linkActive : $linkInactive ?>">
        <i class="fa-solid fa-box text-base"></i>
        <span>Produtos</span>
    </a>
</li>
```

E em `SharedController::getSidebar()` (`src/Shared/Http/Controllers/SharedController.php`):

```php
'activeProduto' => $activePage === 'produto',
'urlProduto'    => Url::path('/produto'),
```

## 10. Banco de dados

Crie uma migration (não executa nada no banco; é só o arquivo `.sql`):

```
.\sgc migration:novo Produto criar_tabela_produto
```

Com `--com-tabela`, o `sgc modulo` já faz isso. Compare com `tb_exemplo` no `src/database/base.sql`: `id`
em UUID (`char(36)`), `version` para o lock otimista e `created_at`/`updated_at`. Não
acrescente a tabela ao `base.sql`: os testes de integração aplicam o `base.sql` e todas as migrations, então a
tabela existe nos testes só por ter a migration. No fim, `.\sgc base:gerar` junta tudo num `base_completo.sql`.

---

## Registro automático

Nada para registrar. `src/bootstrap.php` faz `glob` em `Modules/*/dependencies.php` e `src/routes.php`
faz `glob` em `Modules/*/routes.php`. Criou a pasta, o módulo existe.

## Regras entre módulos

- Pode usar `Core` e `Shared` à vontade.
- Para usar outro módulo, só pelo contrato: interfaces (`I*Service`, `I*Repository`), exceptions, enums e
  value objects do `Domain` e middlewares. **Nunca** a classe concreta de `Services` ou `Infrastructure` de
  outro módulo, nem SQL na tabela dele.

## Checklist de um módulo completo

- [ ] `Domain`: entidade, exceção e `I*Repository`
- [ ] `Dto` de criar e editar
- [ ] `Services`: interface e implementação com as regras
- [ ] `Infrastructure`: repositório (SQL com `prepare`) e, se quiser, auditoria
- [ ] `Http`: `Request` com regras de validação e `Controller` fino
- [ ] `routes.php` e `dependencies.php`
- [ ] `Views/<Modulo>/` com index, criar e editar (só tokens do tema, `csrf()` nos formulários)
- [ ] Tabela: só a migration (não edite o `base.sql`)
- [ ] Link no menu (`sidebar.php` e `SharedController`)
- [ ] Testes: unitário do service e integração do repositório
- [ ] `npm run build` rodado, se usou classe nova
