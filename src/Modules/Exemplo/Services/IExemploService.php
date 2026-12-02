<?php

declare(strict_types=1);

namespace Src\Modules\Exemplo\Services;

use Src\Modules\Exemplo\Domain\Exemplo;
use Src\Modules\Exemplo\Dto\CriarExemploDto;
use Src\Modules\Exemplo\Dto\EditExemploDto;

interface IExemploService
{
    public function create(CriarExemploDto $dto): Exemplo;
    public function update(EditExemploDto $dto): Exemplo;
    public function delete(string $id): bool;
    public function getAll(): array;
    public function getById(string $id): Exemplo;
    public function count(): int;
}
