<?php

/**
 * Front controller - satu-satunya titik masuk aplikasi.
 * Document root web server HARUS diarahkan ke folder public/.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

use App\Core\App;
use App\Core\Request;
use App\Core\Router;

App::boot();

$router = new Router();
require BASE_PATH . '/config/routes.php';

App::handle($router, Request::capture())->send();
