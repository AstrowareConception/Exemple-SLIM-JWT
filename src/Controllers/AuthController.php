<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\Database;
use Firebase\JWT\JWT;

class AuthController
{
    private array $settings;
    private Database $database;

    public function __construct(array $settings, Database $database)
    {
        $this->settings = $settings;
        $this->database = $database;
    }

    public function register($request, $response)
    {
        $data = (array)$request->getParsedBody();
        $email = trim((string)($data['email'] ?? ''));
        $password = (string)($data['password'] ?? '');
        if ($email === '' || $password === '') {
            return $this->json($response, 400, ['error' => 'email and password are required']);
        }

        $db = $this->database->get();
        // Basic email uniqueness check
        $exists = $db->get('users', 'id', ['email' => $email]);
        if ($exists) {
            return $this->json($response, 409, ['error' => 'email already registered']);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        // First registered user becomes admin for convenience
        $totalUsers = (int)$db->count('users');
        $isAdmin = $totalUsers === 0 ? 1 : 0;

        $db->insert('users', [
            'email' => $email,
            'password_hash' => $hash,
            'created_at' => gmdate('c'),
            'is_admin' => $isAdmin
        ]);
        $userId = (int)$db->id();

        return $this->json($response, 201, [
            'id' => $userId,
            'email' => $email,
            'is_admin' => (bool)$isAdmin
        ]);
    }

    public function login($request, $response)
    {
        $data = (array)$request->getParsedBody();
        $email = trim((string)($data['email'] ?? ''));
        $password = (string)($data['password'] ?? '');
        if ($email === '' || $password === '') {
            return $this->json($response, 400, ['error' => 'email and password are required']);
        }

        $db = $this->database->get();
        $user = $db->get('users', ['id', 'password_hash', 'is_admin'], ['email' => $email]);
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return $this->json($response, 401, ['error' => 'invalid credentials']);
        }

        $now = time();
        $exp = $now + (60 * ((int)($this->settings['jwt']['expire_min'] ?? 60)));
        $payload = [
            'iss' => $this->settings['jwt']['issuer'] ?? '',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $exp,
            'sub' => (int)$user['id'],
            'is_admin' => (bool)($user['is_admin'] ?? 0)
        ];
        $token = JWT::encode($payload, $this->settings['jwt']['secret'], 'HS256');

        return $this->json($response, 200, [
            'token' => $token,
            'expires_at' => gmdate('c', $exp),
            'is_admin' => (bool)($user['is_admin'] ?? 0)
        ]);
    }

    private function json($response, int $status, array $data)
    {
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }
}
