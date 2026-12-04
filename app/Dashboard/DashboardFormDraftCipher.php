<?php
declare(strict_types=1);

namespace App\Dashboard;

/** AES-256-GCM envelope encryption for persisted form drafts. */
final class DashboardFormDraftCipher
{
    private string $key;

    public function __construct(string $applicationKey)
    {
        if (strlen($applicationKey) < 32) {
            throw new \RuntimeException('A dedicated APP_KEY of at least 32 characters is required for form draft encryption.');
        }
        $this->key = hash('sha256', $applicationKey, true);
    }

    /** @return array{ciphertext:string,nonce:string,tag:string} */
    public function encrypt(string $plaintext, string $associatedData): array
    {
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $associatedData, 16);
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            throw new \RuntimeException('Form draft encryption failed.');
        }
        return ['ciphertext' => $ciphertext, 'nonce' => $nonce, 'tag' => $tag];
    }

    public function decrypt(string $ciphertext, string $nonce, string $tag, string $associatedData): string
    {
        if (strlen($nonce) !== 12 || strlen($tag) !== 16) {
            throw new \UnexpectedValueException('Stored form draft envelope is invalid.');
        }
        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $associatedData);
        if (!is_string($plaintext)) {
            throw new \UnexpectedValueException('Form draft authentication failed.');
        }
        return $plaintext;
    }
}
