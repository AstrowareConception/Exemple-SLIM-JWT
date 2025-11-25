<?php
declare(strict_types=1);

namespace App;

use Slim\App;
use Slim\Routing\RouteCollectorProxy;
use App\Controllers\AuthController;
use App\Controllers\FileController;
use App\Controllers\UsersController;
use App\Middleware\JwtMiddleware;

final class Routes
{
    public static function register(App $app): void
    {
        // Health
        $app->get('/', function ($request, $response) {
            $response->getBody()->write(json_encode(['status' => 'ok']));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // Auth
        $app->post('/api/register', [AuthController::class, 'register']);
        $app->post('/api/login', [AuthController::class, 'login']);

        // Files (protected)
        $app->group('/api', function (RouteCollectorProxy $group) {
            $group->post('/upload', [FileController::class, 'upload']);
            $group->get('/files', [FileController::class, 'listFiles']);
            $group->get('/files/{id}/download', [FileController::class, 'download']);
            $group->delete('/files/{id}', [FileController::class, 'delete']);

            // Users
            $group->delete('/users/{id}', [UsersController::class, 'delete']);
        })->add(JwtMiddleware::class);
    }
}
