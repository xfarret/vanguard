<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Entity\User;
use App\Service\UserService;
use App\Tests\Controller\Ui\BrowserEventsTrait;
use App\Tests\Factory\UserFactory;
use App\Twig\Components\Profile\SessionManager;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Sessions du profil (SessionTest de Laravel).
 */
final class SessionsTest extends WebTestCase
{
    use BrowserEventsTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/sessions');

        self::assertResponseRedirects('/login');
    }

    public function testThePageCanBeVisited(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/sessions');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-live-name-value="Profile:SessionManager"]');
        self::assertSelectorTextContains('[data-live-name-value="Profile:SessionManager"] [role="alert"]', 'The list of active sessions is not available');
    }

    public function testThePageCanBeVisitedWithAnotherLanguage(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne(['language' => 'da']));

        $client->request('GET', '/profile/sessions');

        self::assertResponseIsSuccessful();
    }

    public function testAWrongPasswordDoesNotLogOutTheOtherSessions(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();
        $hash = $user->getPassword();

        $component = $this->manager($client, $user)->set('confirmationPassword', 'wrong_password')->call('logoutOtherBrowserSessions');

        self::assertSame('The password is incorrect.', self::sessions($component)->error);
        self::assertStringContainsString('The password is incorrect.', $component->render()->crawler()->text());
        self::assertSame($hash, self::reload($user)->getPassword());
    }

    public function testThePasswordIsRequired(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, self::userWithPassword())->call('logoutOtherBrowserSessions');

        self::assertSame('The password field is required.', self::sessions($component)->error);
    }

    public function testTheOtherSessionsAreLoggedOutAndTheCurrentOneStays(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();
        $hash = $user->getPassword();

        $component = $this->manager($client, $user)->set('confirmationPassword', 'password')->call('logoutOtherBrowserSessions');

        self::assertSame(['type' => 'success', 'message' => 'All other browser sessions have been successfully terminated.'], self::dispatchedToast($component->render()));
        self::assertSame([['close-modal', 'confirm-logout-other-browser-sessions']], self::dispatchedModalEvents($component->render()));
        $newHash = self::reload($user)->getPassword();
        self::assertNotSame($hash, $newHash);
        self::assertTrue(password_verify('password', (string) $newHash));

        $client->request('GET', '/profile/sessions');
        self::assertResponseIsSuccessful();
    }

    public function testASessionWithTheOldPasswordHashIsLoggedOut(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();
        $client->loginUser($user);
        $client->request('GET', '/profile/sessions');
        self::assertResponseIsSuccessful();

        // Une autre session vient de demander la déconnexion des autres sessions.
        self::getContainer()->get(UserService::class)->logoutOtherSessions(self::reload($user), 'password');
        $client->request('GET', '/profile/sessions');

        self::assertResponseRedirects('/login');
    }

    private function manager(KernelBrowser $client, User $user): TestLiveComponent
    {
        return $this->createLiveComponent('Profile:SessionManager', client: $client)->actingAs($user);
    }

    private static function sessions(TestLiveComponent $component): SessionManager
    {
        $manager = $component->component();
        self::assertInstanceOf(SessionManager::class, $manager);

        return $manager;
    }

    private static function userWithPassword(): User
    {
        return UserFactory::createOne(['password' => password_hash('password', \PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    private static function reload(User $user): User
    {
        $reloaded = UserFactory::repository()->find($user->getId());
        self::assertInstanceOf(User::class, $reloaded);

        return $reloaded;
    }
}
