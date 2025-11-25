<?php
declare(strict_types=1);

use Slim\Factory\AppFactory;
use App\Bootstrap;

require __DIR__ . '/../vendor/autoload.php';

// Bootstrap the application (Dotenv, Container, DB, Routes)
$app = Bootstrap::createApp();

// Run app
$app->run();
