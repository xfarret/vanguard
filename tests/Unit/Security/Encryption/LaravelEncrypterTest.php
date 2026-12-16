<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Encryption;

use App\Security\Encryption\EncryptionException;
use App\Security\Encryption\LaravelEncrypter;
use PHPUnit\Framework\TestCase;

final class LaravelEncrypterTest extends TestCase
{
    // Clé de test et valeur chiffrée par Illuminate\Encryption\Encrypter::encryptString()
    // (Laravel 13), pour vérifier la compatibilité dans les deux sens.
    private const string KEY = 'base64:1eaXC1MEk/59OPjieK4i7TZeh+Y8C43qR/1k9z0COJ0=';
    private const string LARAVEL_PAYLOAD = 'eyJpdiI6IkpHeWlCN3ZjQzNWRFhaSzlVdXFJK3c9PSIsInZhbHVlIjoiY1FSYU04R1V1UHd3aWpZQk04VXg1MERUUVk0YkExZ0cwbjNKSUlEa3hJUT0iLCJtYWMiOiI0ODkyNjc5ZTIyN2VmNGU2M2Q4ZGFkYTZiNmMxZTQ1NmNiYjk5ZTZiZTdmNWY3ZmM1M2UzMmRiZDk5NmYzOGJhIiwidGFnIjoiIn0=';
    private const string LARAVEL_PLAINTEXT = 'clé S3 ünïcode / secrète';

    public function testDecryptsAValueEncryptedByLaravel(): void
    {
        self::assertSame(self::LARAVEL_PLAINTEXT, (new LaravelEncrypter(self::KEY))->decryptString(self::LARAVEL_PAYLOAD));
    }

    public function testProducesTheLaravelPayloadFormat(): void
    {
        $payload = (new LaravelEncrypter(self::KEY))->encryptString('secret');
        $data = json_decode((string) base64_decode($payload, true), true);

        self::assertIsArray($data);
        self::assertSame(['iv', 'value', 'mac', 'tag'], array_keys($data));
        self::assertSame('', $data['tag']);
        self::assertSame(hash_hmac('sha256', $data['iv'].$data['value'], base64_decode(substr(self::KEY, 7))), $data['mac']);
    }

    public function testRoundTrip(): void
    {
        $encrypter = new LaravelEncrypter(self::KEY);
        $payload = $encrypter->encryptString('mot de passe');

        self::assertNotSame($payload, $encrypter->encryptString('mot de passe'), 'Un IV aléatoire par chiffrement');
        self::assertSame('mot de passe', $encrypter->decryptString($payload));
    }

    public function testRejectsAnotherKey(): void
    {
        $other = new LaravelEncrypter('base64:'.base64_encode(str_repeat('k', 32)));

        $this->expectException(EncryptionException::class);
        $other->decryptString(self::LARAVEL_PAYLOAD);
    }

    public function testRejectsATamperedValue(): void
    {
        $data = json_decode(base64_decode(self::LARAVEL_PAYLOAD, true), true);
        self::assertIsArray($data);
        $data['value'] = base64_encode('modifié');

        $this->expectException(EncryptionException::class);
        (new LaravelEncrypter(self::KEY))->decryptString(base64_encode((string) json_encode($data)));
    }

    public function testDetectsPlainValues(): void
    {
        $encrypter = new LaravelEncrypter(self::KEY);

        self::assertTrue($encrypter->looksEncrypted(self::LARAVEL_PAYLOAD));
        self::assertFalse($encrypter->looksEncrypted('motdepasse-en-clair'));
        self::assertFalse($encrypter->looksEncrypted(base64_encode('{"iv":"x"}')));
    }

    public function testRejectsAKeyOfTheWrongSize(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new LaravelEncrypter('base64:'.base64_encode('trop courte'));
    }
}
