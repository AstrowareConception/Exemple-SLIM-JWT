<?php
declare(strict_types=1);

namespace App\Services;

use Medoo\Medoo;

class Database
{
    private Medoo $db;
    private string $dbFile;
    private string $storageDir;

    public function __construct(string $dbFile, string $storageDir)
    {
        $this->dbFile = $dbFile;
        $this->storageDir = $storageDir;

        if (!is_dir($storageDir)) {
            @mkdir($storageDir, 0775, true);
        }

        $this->db = new Medoo([
            'type' => 'sqlite',
            'database' => $dbFile,
        ]);
    }

    public function get(): Medoo
    {
        return $this->db;
    }

    public function migrate(): void
    {
        // Create users table
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT UNIQUE NOT NULL,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL
            )'
        );

        // Ensure is_admin column exists (SQLite ALTER TABLE is simple for adding columns)
        try {
            $cols = $this->db->query('PRAGMA table_info(users)')->fetchAll(\PDO::FETCH_ASSOC);
            $hasAdmin = false;
            foreach ($cols as $col) {
                if (isset($col['name']) && $col['name'] === 'is_admin') {
                    $hasAdmin = true;
                    break;
                }
            }
            if (!$hasAdmin) {
                $this->db->query('ALTER TABLE users ADD COLUMN is_admin INTEGER NOT NULL DEFAULT 0');
            }
        } catch (\Throwable $e) {
            // ignore migration error (older SQLite versions still support PRAGMA table_info)
        }

        // Create files table
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS files (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                original_name TEXT NOT NULL,
                path TEXT NOT NULL,
                size_bytes INTEGER NOT NULL,
                created_at TEXT NOT NULL,
                FOREIGN KEY(user_id) REFERENCES users(id)
            )'
        );
    }
}
