<?php

declare(strict_types=1);

use Src\Core\Container;
use Src\Core\Database;

Container::set(Database::class, static function () {
    return new Database();
});
