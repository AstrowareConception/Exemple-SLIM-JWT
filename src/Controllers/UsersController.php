<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\Database;

class UsersController
{
    private array $settings;
    private Database $database;

    public function __construct(array $settings, Database $database)
    {
        $this->settings = $settings;
        $this->database = $database;
    }

    public function delete($request, $response, $args)
    {
        $currentUserId = (int)$request->getAttribute('user_id', 0);
        $isAdmin = (bool)$request->getAttribute('is_admin', false);
        $targetUserId = (int)($args['id'] ?? 0);
        if ($currentUserId <= 0) {
            return $this->json($response, 401, ['error' => 'Unauthorized']);
        }
        if ($targetUserId <= 0) {
            return $this->json($response, 400, ['error' => 'invalid user id']);
        }

        if (!$isAdmin && $currentUserId !== $targetUserId) {
            return $this->json($response, 403, ['error' => 'forbidden']);
        }

        $db = $this->database->get();
        $user = $db->get('users', ['id'], ['id' => $targetUserId]);
        if (!$user) {
            return $this->json($response, 404, ['error' => 'user not found']);
        }

        // Delete user's files (disk + DB)
        $files = $db->select('files', ['id', 'path'], ['user_id' => $targetUserId]);
        if (is_array($files)) {
            foreach ($files as $f) {
                $path = (string)$f['path'];
                if (is_file($path)) {
                    @unlink($path);
                }
            }
            $db->delete('files', ['user_id' => $targetUserId]);
        }

        // Delete user
        $db->delete('users', ['id' => $targetUserId]);

        return $response->withStatus(204);
    }

    private function json($response, int $status, array $data)
    {
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
