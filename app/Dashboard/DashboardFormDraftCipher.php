<?php
declare(strict_types=1);

namespace App\\Dashboard;

/** AES-256-GCM envelope encryption with an explicit, rotatable key ring. */
final class DashboardFormDraftCipher
{
    /** @var array<string,string> */
    private array $keys = [];
    private string $activeKeyId;

    /**
     * @param string|array<string,string> $applicationKeys A legacy single key or key-id => secret map.
     */
    public function __construct(string|array $applicationKeys, ?string $activeKeyId = null)
    {
        if (is_string($applicationKeys)) {
            $applicationKeys = ['legacy' => $applicationKeys];
            $activeKeyId = 'legacy';
        }
        if ($applicationKeys === [] || $activeKeyId === null
            || preg_match('/^[a-z0-9_-]{1,32}$/', $activeKeyId) !== 1
            || !array_key_exists($activeKeyId, $applicationKeys)) {
            throw new \\RuntimeException('A valid active dashboard form draft encryption key is required.');
        }
        foreach ($applicationKeys as $keyId => $secret) {
            if (!is_string($keyId) || preg_match('/^[a-z0-9_-]{1,32}$/', $keyId) !== 1
                || !is_string($secret) || strlen($secret) < 32) {
                throw new \\RuntimeException('Every dashboard form draft key must have a valid id and at least 32 characters.');
            }
            $this->keys[$keyId] = hash('sha256', $secret, true);
        }
        $this->activeKeyId = $activeKeyId;
    }

    /** @return array{ciphertext:string,nonce:string,tag:string,key_id:string} */
    public function encrypt(string $plaintext, string $associatedData): array
    {
        $nonce = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $this->keys[$this->activeKeyId], OPENSSL_RAW_DATA, $nonce, $tag, $associatedData, 16);
        if (!is_string($ciphertext) || strlen($tag) !== 16) {
            throw new \\RuntimeException('Form draft encryption failed.');
        }
        return ['ciphertext' => $ciphertext, 'nonce' => $nonce, 'tag' => $tag, 'key_id' => $this->activeKeyId];
    }

    public function decrypt(string $ciphertext, string $nonce, string $tag, string $associatedData, string $keyId = 'legacy'): string
    {
        if (strlen($nonce) !== 12 || strlen($tag) !== 16) {
            throw new \\UnexpectedValueException('Stored form draft envelope is invalid.');
        }
        if (!isset($this->keys[$keyId])) {
            throw new \\RuntimeException('The encryption key required by a stored form draft is not configured.');
        }
        $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $this->keys[$keyId], OPENSSL_RAW_DATA, $nonce, $tag, $associatedData);
        if (!is_string($plaintext)) {
            throw new \\UnexpectedValueException('Form draft authentication failed.');
        }
        return $plaintext;
    }
}
