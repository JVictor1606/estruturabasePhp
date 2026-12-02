<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * O MySQL não respondeu (desligado, host/porta/usuário errados). É o ÚNICO caso em que os testes de
 * integração são pulados. Erro de SQL no schema NÃO é isto: esse falha o teste.
 */
final class BancoIndisponivel extends RuntimeException
{
}
