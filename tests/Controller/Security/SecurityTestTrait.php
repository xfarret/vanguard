<?php

declare(strict_types=1);

namespace App\Tests\Controller\Security;

use App\Entity\User;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

trait SecurityTestTrait
{
    /**
     * Haché bcrypt comme ceux de Laravel (« password »).
     *
     * @param array<string, mixed> $attributes
     */
    private static function laravelUser(array $attributes = []): User
    {
        return UserFactory::createOne($attributes + ['password' => password_hash('password', \PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    /**
     * Les compteurs des limiteurs sont dans Redis et survivent aux tests.
     */
    private static function clearRateLimiters(): void
    {
        self::getContainer()->get('cache.rate_limiter')->clear();
    }

    private static function submitLogin(KernelBrowser $client, string $email, string $password, bool $remember = false): void
    {
        $crawler = $client->request('GET', '/login');
        $form = $crawler->selectButton('Log in')->form(['email' => $email, 'password' => $password]);
        if ($remember) {
            $checkbox = $form['_remember_me'];
            self::assertInstanceOf(ChoiceFormField::class, $checkbox);
            $checkbox->tick();
        }
        $client->submit($form);
    }
}
