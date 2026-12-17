<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Entity\User;
use App\Tests\Factory\PersonalAccessTokenFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Client d'API authentifié par un jeton de Sanctum, comme Sanctum::actingAs() dans les tests Laravel.
 */
trait ApiTestTrait
{
    private static function apiClient(): KernelBrowser
    {
        $client = self::createClient();
        $client->setServerParameter('HTTP_ACCEPT', 'application/json');
        // Les compteurs des limiteurs sont dans Redis, et les identifiants des utilisateurs
        // reviennent d'un test à l'autre.
        self::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    /**
     * @param list<string> $abilities
     */
    private static function actingAs(KernelBrowser $client, ?User $user = null, array $abilities = ['*']): User
    {
        $user ??= UserFactory::createOne();
        $client->setServerParameter('HTTP_AUTHORIZATION', 'Bearer '.self::createToken($user, $abilities));

        return $user;
    }

    /**
     * @param list<string> $abilities
     */
    private static function createToken(User $user, array $abilities = ['*']): string
    {
        $secret = bin2hex(random_bytes(20));
        $token = PersonalAccessTokenFactory::createOne([
            'tokenableId' => (int) $user->getId(),
            'token' => hash('sha256', $secret),
            'abilities' => json_encode($abilities, \JSON_THROW_ON_ERROR),
        ]);

        return $token->getId().'|'.$secret;
    }

    /**
     * @return array<string, mixed>
     */
    private static function json(KernelBrowser $client): array
    {
        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
