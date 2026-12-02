<?php

declare(strict_types=1);

use Src\Core\ErrorHandler;
use Src\Core\Router;
use Src\Core\FileService;
use Src\Core\Session;
use Src\Core\SecurityHeaders;

date_default_timezone_set('America/Sao_Paulo');

require __DIR__ . '/../vendor/autoload.php';

// Antes de tudo: até um erro no .env ou no bootstrap vai para o log.
ErrorHandler::registrar();

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
$dotenv->load();

Session::iniciar();
SecurityHeaders::enviar();

require __DIR__ . '/../src/bootstrap.php';
$routes = require __DIR__ . '/../src/routes.php';

FileService::init(
    basePath: __DIR__ . '/../public/uploads',
    baseUrl: '/uploads'
);

$router = new Router();
$routes($router);
$router->run();
