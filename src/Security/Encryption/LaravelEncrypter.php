<?php

declare(strict_types=1);

namespace App\Security\Encryption;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Chiffrement compatible avec Illuminate\Encryption\Encrypter (AES-256-CBC + HMAC-SHA256),
 * sans sérialisation PHP : équivalent de Crypt::encryptString() et du cast « encrypted ».
 *
 * Symfony garde le format et la clé (APP_KEY) de Laravel : les secrets en base restent
 * lisibles par les deux applications, ce qui permet un retour arrière après la bascule.
 * Format : base64(JSON {iv, value, mac, tag}), où value est le chiffré en base64 et
 * mac = HMAC-SHA256(iv en base64 . value, clé).
 */
#[Autoconfigure(public: true)]
final readonly class LaravelEncrypter
{
    private const string CIPHER = 'aes-256-cbc';

    private string $key;

    public function __construct(
        #[Autowire(env: 'LARAVEL_APP_KEY')]
        #[\SensitiveParameter]
        string $appKey,
    ) {
        $key = str_starts_with($appKey, 'base64:') ? base64_decode(substr($appKey, 7), true) : $appKey;
        if (!\is_string($key) || 32 !== \strlen($key)) {
            throw new \InvalidArgumentException('LARAVEL_APP_KEY doit être une clé AES-256 (32 octets, au format « base64:… » de Laravel).');
        }
        $this->key = $key;
    }

    public function encryptString(#[\SensitiveParameter] string $value): string
    {
        $iv = random_bytes(16);
        $encrypted = openssl_encrypt($value, self::CIPHER, $this->key, 0, $iv);
        if (false === $encrypted) {
            throw new EncryptionException('Le chiffrement a échoué.');
        }
        $iv = base64_encode($iv);

        return base64_encode(json_encode(
            ['iv' => $iv, 'value' => $encrypted, 'mac' => $this->mac($iv, $encrypted), 'tag' => ''],
            \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR,
        ));
    }

    public function decryptString(string $payload): string
    {
        $data = $this->payload($payload);
        if (null === $data) {
            throw new EncryptionException('La valeur n\'est pas une donnée chiffrée par Laravel.');
        }
        if (!hash_equals($this->mac($data['iv'], $data['value']), $data['mac'])) {
            throw new EncryptionException('Le MAC est invalide : la clé ne correspond pas ou la donnée a été modifiée.');
        }
        $decrypted = openssl_decrypt($data['value'], self::CIPHER, $this->key, 0, (string) base64_decode($data['iv'], true));
        if (false === $decrypted) {
            throw new EncryptionException('Le déchiffrement a échoué.');
        }

        return $decrypted;
    }

    /**
     * Indique si la valeur a le format d'une donnée chiffrée par Laravel, sans vérifier la clé.
     */
    public function looksEncrypted(string $value): bool
    {
        return null !== $this->payload($value);
    }

    /**
     * @return array{iv: string, value: string, mac: string}|null
     */
    private function payload(string $payload): ?array
    {
        $json = base64_decode($payload, true);
        if (false === $json) {
            return null;
        }
        $data = json_decode($json, true);
        if (!\is_array($data)) {
            return null;
        }
        foreach (['iv', 'value', 'mac'] as $item) {
            if (!isset($data[$item]) || !\is_string($data[$item])) {
                return null;
            }
        }
        $iv = base64_decode($data['iv'], true);
        if (false === $iv || 16 !== \strlen($iv)) {
            return null;
        }

        return ['iv' => $data['iv'], 'value' => $data['value'], 'mac' => $data['mac']];
    }

    private function mac(string $iv, string $value): string
    {
        return hash_hmac('sha256', $iv.$value, $this->key);
    }
}
