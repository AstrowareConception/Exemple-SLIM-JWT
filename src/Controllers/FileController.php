<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Services\Database;
use App\Services\Crypto;
use Slim\Psr7\Stream;

class FileController
{
    private array $settings;
    private Database $database;
    private Crypto $crypto;

    public function __construct(array $settings, Database $database, Crypto $crypto)
    {
        $this->settings = $settings;
        $this->database = $database;
        $this->crypto = $crypto;
    }

    public function upload($request, $response)
    {
        $userId = (int)$request->getAttribute('user_id', 0);
        if ($userId <= 0) {
            return $this->json($response, 401, ['error' => 'Unauthorized']);
        }

        $uploadedFiles = $request->getUploadedFiles();
        if (!isset($uploadedFiles['file'])) {
            return $this->json($response, 400, ['error' => 'file field is required']);
        }
        $file = $uploadedFiles['file'];
        if ($file->getError() !== UPLOAD_ERR_OK) {
            return $this->json($response, 400, ['error' => 'upload failed', 'code' => $file->getError()]);
        }

        $originalName = $file->getClientFilename();
        $stream = $file->getStream();
        $contents = (string)$stream;

        // Encrypt
        $aad = 'uid:' . $userId . ';name:' . $originalName;
        $encrypted = $this->crypto->encrypt($contents, $aad);

        // Store to disk
        $uploadsDir = $this->settings['paths']['uploads'];
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0775, true);
        }
        $randomName = bin2hex(random_bytes(16)) . '.bin';
        $path = rtrim($uploadsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $randomName;
        file_put_contents($path, $encrypted);

        // Save meta in DB
        $db = $this->database->get();
        $db->insert('files', [
            'user_id' => $userId,
            'original_name' => $originalName,
            'path' => $path,
            'size_bytes' => strlen($encrypted),
            'created_at' => gmdate('c')
        ]);
        $id = (int)$db->id();

        return $this->json($response, 201, [
            'id' => $id,
            'original_name' => $originalName,
            'size_bytes' => strlen($encrypted)
        ]);
    }

    public function listFiles($request, $response)
    {
        $userId = (int)$request->getAttribute('user_id', 0);
        $isAdmin = (bool)$request->getAttribute('is_admin', false);
        if ($userId <= 0) {
            return $this->json($response, 401, ['error' => 'Unauthorized']);
        }
        $db = $this->database->get();
        if ($isAdmin) {
            $rows = $db->select('files', ['id', 'user_id', 'original_name', 'size_bytes', 'created_at'], ['ORDER' => ['id' => 'DESC']]);
        } else {
            $rows = $db->select('files', ['id', 'original_name', 'size_bytes', 'created_at'], ['user_id' => $userId, 'ORDER' => ['id' => 'DESC']]);
        }
        return $this->json($response, 200, ['files' => $rows, 'admin' => $isAdmin]);
    }

    private function json($response, int $status, array $data)
    {
        $response->getBody()->write(json_encode($data));
        return $response->withHeader('Content-Type', 'application/json')->withStatus($status);
    }

    public function download($request, $response, $args)
    {
        $currentUserId = (int)$request->getAttribute('user_id', 0);
        $isAdmin = (bool)$request->getAttribute('is_admin', false);
        $fileId = (int)($args['id'] ?? 0);
        if ($currentUserId <= 0) {
            return $this->json($response, 401, ['error' => 'Unauthorized']);
        }
        if ($fileId <= 0) {
            return $this->json($response, 400, ['error' => 'invalid file id']);
        }

        $db = $this->database->get();
        $row = $db->get('files', ['id','user_id','original_name','path'], ['id' => $fileId]);
        if (!$row) {
            return $this->json($response, 404, ['error' => 'file not found']);
        }
        if (!$isAdmin && (int)$row['user_id'] !== $currentUserId) {
            return $this->json($response, 403, ['error' => 'forbidden']);
        }
        $path = (string)$row['path'];
        if (!is_file($path)) {
            return $this->json($response, 410, ['error' => 'file missing on disk']);
        }
        $encrypted = file_get_contents($path);
        if ($encrypted === false) {
            return $this->json($response, 500, ['error' => 'cannot read file']);
        }
        $aad = 'uid:' . (int)$row['user_id'] . ';name:' . (string)$row['original_name'];
        try {
            $plain = $this->crypto->decrypt($encrypted, $aad);
        } catch (\Throwable $e) {
            return $this->json($response, 500, ['error' => 'decryption failed']);
        }

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $plain);
        rewind($stream);
        $body = new Stream($stream);

        $filename = (string)$row['original_name'];
        return $response
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename="' . addslashes($filename) . '"')
            ->withBody($body)
            ->withStatus(200);
    }

    public function delete($request, $response, $args)
    {
        $currentUserId = (int)$request->getAttribute('user_id', 0);
        $isAdmin = (bool)$request->getAttribute('is_admin', false);
        $fileId = (int)($args['id'] ?? 0);
        if ($currentUserId <= 0) {
            return $this->json($response, 401, ['error' => 'Unauthorized']);
        }
        if ($fileId <= 0) {
            return $this->json($response, 400, ['error' => 'invalid file id']);
        }

        $db = $this->database->get();
        $row = $db->get('files', ['id','user_id','path'], ['id' => $fileId]);
        if (!$row) {
            return $this->json($response, 404, ['error' => 'file not found']);
        }
        if (!$isAdmin && (int)$row['user_id'] !== $currentUserId) {
            return $this->json($response, 403, ['error' => 'forbidden']);
        }

        // Delete file from disk
        $path = (string)$row['path'];
        if (is_file($path)) {
            @unlink($path);
        }
        // Delete from DB
        $db->delete('files', ['id' => $fileId]);
        return $response->withStatus(204);
    }
}
