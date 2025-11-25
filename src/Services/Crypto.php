<?php
declare(strict_types=1);

namespace App\Services;

class Crypto
{
    private string $key;

    public function __construct(string $keyBase64)
    {
        if (empty($keyBase64)) {
            throw new \RuntimeException('FILE_ENCRYPTION_KEY_BASE64 is not set');
        }
        $key = base64_decode($keyBase64, true);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('Invalid FILE_ENCRYPTION_KEY_BASE64: must be base64 of 32 bytes');
        }
        $this->key = $key;
    }

    // AES-256-GCM: returns binary: iv(12) | ciphertext | tag(16)
    public function encrypt(string $plaintext, ?string $aad = null): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag, $aad ?? '', 16);
        if ($cipher === false) {
            throw new \RuntimeException('Encryption failed');
        }
        return $iv . $cipher . $tag;
    }

    public function decrypt(string $data, ?string $aad = null): string
    {
        if (strlen($data) < 12 + 16) {
            throw new \RuntimeException('Invalid encrypted data');
        }
        $iv = substr($data, 0, 12);
        $tag = substr($data, -16);
        $cipher = substr($data, 12, -16);
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $iv, $tag, $aad ?? '');
        if ($plain === false) {
            throw new \RuntimeException('Decryption failed');
        }
        return $plain;
    }
}
