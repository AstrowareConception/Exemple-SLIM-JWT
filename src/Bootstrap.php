<?php
declare(strict_types=1);

namespace App;

use Slim\Factory\AppFactory;
use Psr\Container\ContainerInterface;
use DI\Container;
use Dotenv\Dotenv;
use App\Services\Database;
use App\Services\Crypto;
use App\Middleware\JwtMiddleware;
use Slim\App;

final class Bootstrap
{
    public static function createApp(): App
    {
        // Load .env if present
        if (file_exists(__DIR__ . '/../.env')) {
            $dotenv = Dotenv::createImmutable(__DIR__ . '/..');
            $dotenv->load();
        }

        $container = new Container();

        // Register settings
        $container->set('settings', function () {
            return [
                'debug' => ($_ENV['APP_DEBUG'] ?? 'false') === 'true',
                'jwt' => [
                    'secret' => $_ENV['JWT_SECRET'] ?? 'changeme',
                    'issuer' => $_ENV['JWT_ISSUER'] ?? 'http://localhost:8080',
                    'expire_min' => (int)($_ENV['JWT_EXPIRE_MIN'] ?? '60'),
                ],
                'db' => [
                    'database_file' => $_ENV['DB_PATH'] ?? __DIR__ . '/../storage/database.sqlite',
                ],
                'encryption' => [
                    'key_base64' => $_ENV['FILE_ENCRYPTION_KEY_BASE64'] ?? '',
                ],
                'paths' => [
                    'uploads' => __DIR__ . '/../uploads',
                    'storage' => __DIR__ . '/../storage',
                ]
            ];
        });

        // Database service
        $container->set(Database::class, function (ContainerInterface $c) {
            $settings = $c->get('settings');
            $db = new Database($settings['db']['database_file'], $settings['paths']['storage']);
            $db->migrate();
            return $db;
        });

        // Crypto service
        $container->set(Crypto::class, function (ContainerInterface $c) {
            $settings = $c->get('settings');
            return new Crypto($settings['encryption']['key_base64']);
        });

        // Middleware & Controllers
        $container->set(\App\Middleware\JwtMiddleware::class, function (ContainerInterface $c) {
            return new \App\Middleware\JwtMiddleware($c->get('settings'));
        });
        $container->set(\App\Controllers\AuthController::class, function (ContainerInterface $c) {
            return new \App\Controllers\AuthController($c->get('settings'), $c->get(Database::class));
        });
        $container->set(\App\Controllers\FileController::class, function (ContainerInterface $c) {
            return new \App\Controllers\FileController($c->get('settings'), $c->get(Database::class), $c->get(Crypto::class));
        });
        $container->set(\App\Controllers\UsersController::class, function (ContainerInterface $c) {
            return new \App\Controllers\UsersController($c->get('settings'), $c->get(Database::class));
        });

        AppFactory::setContainer($container);
        $app = AppFactory::create();

        // Base path handling (support subfolder deployments like /Exemple-SLIM-JWT)
        // Priority: .env BASE_PATH > auto-detect from SCRIPT_NAME
        $basePathEnv = $_ENV['BASE_PATH'] ?? '';
        if ($basePathEnv !== '') {
            $app->setBasePath(rtrim($basePathEnv, '/'));
        } else {
            $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
            $dir = str_replace('\\', '/', dirname($scriptName));
            // When front controller lives in /public, trim that segment
            $autoBase = preg_replace('#/public/?$#', '', $dir);
            if (!empty($autoBase) && $autoBase !== '/') {
                $app->setBasePath($autoBase);
            }
        }

        // Body parsing (JSON, form, multipart)
        $app->addBodyParsingMiddleware();

        // Routing middleware is required in Slim 4
        $app->addRoutingMiddleware();

        // Error middleware (add last so it's the outermost and can catch exceptions)
        $displayErrors = $container->get('settings')['debug'] ?? false;
        $app->addErrorMiddleware($displayErrors, true, true);

        // Register routes
        Routes::register($app);

        return $app;
    }
}
