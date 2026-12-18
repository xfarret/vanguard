<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Security\Api\TokenAbilities;
use App\Tests\Controller\Ui\BrowserEventsTrait;
use App\Tests\Factory\PersonalAccessTokenFactory;
use App\Tests\Factory\UserFactory;
use App\Twig\Components\Profile\ApiTokenManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Jetons d'API du profil (ApiTokenManagerTest de Laravel).
 */
final class ApiTokenTest extends WebTestCase
{
    use BrowserEventsTrait;
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/api');

        self::assertResponseRedirects('/login');
    }

    public function testThePageCanBeVisited(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/api');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'No API Tokens');
        self::assertSelectorExists('[data-live-name-value="Profile:ApiTokenManager"]');
    }

    public function testATokenIsCreatedWithTheSelectedAbilities(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $component = $this->manager($client, $user)
            ->set('name', 'API Token')
            ->set('abilities', ['view-backup-destinations' => true, 'create-backup-tasks' => true, 'manage-tags' => false])
            ->call('createApiToken');

        $tokens = self::tokens($user);
        self::assertCount(1, $tokens);
        self::assertSame('API Token', $tokens[0]->getName());
        self::assertSame('["view-backup-destinations","create-backup-tasks"]', $tokens[0]->getAbilities());
        // Un jeton créé depuis le profil n'est pas un jeton mobile (isMobileToken() de Laravel).
        self::assertNull($tokens[0]->getMobileAt());
        self::assertSame(['type' => 'success', 'message' => 'API Token has been created.'], self::dispatchedToast($component->render()));
    }

    public function testTheTokenValueIsShownAfterCreationAndAuthenticates(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $component = $this->manager($client, $user)
            ->set('name', 'API Token')
            ->set('abilities', ['view-backup-destinations' => true])
            ->call('createApiToken');

        $plainTextToken = self::apiTokens($component)->plainTextToken;
        self::assertNotNull($plainTextToken);
        self::assertSame(48, \strlen($plainTextToken));
        self::assertSame([['close-modal', 'create-api-token'], ['open-modal', 'api-token-value']], self::dispatchedModalEvents($component->render()));
        self::assertStringContainsString($plainTextToken, $component->render()->crawler()->filter('code')->text());
        self::assertSame(hash('sha256', $plainTextToken), self::tokens($user)[0]->getToken());
    }

    public function testTheFormIsResetAfterCreation(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, UserFactory::createOne())
            ->set('name', 'API Token')
            ->set('abilities', ['view-backup-destinations' => true, 'create-backup-tasks' => true])
            ->set('expirationOption', 'never')
            ->call('createApiToken');

        $manager = self::apiTokens($component);
        self::assertSame('', $manager->name);
        self::assertSame('1_month', $manager->expirationOption);
        self::assertSame(array_fill_keys(TokenAbilities::ALL, false), $manager->abilities);
    }

    public function testAllAbilitiesAreInitiallyOff(): void
    {
        $client = self::createClient();

        $manager = self::apiTokens($this->manager($client, UserFactory::createOne()));

        self::assertSame(array_fill_keys(TokenAbilities::ALL, false), $manager->abilities);
        $grouped = [];
        foreach (TokenAbilities::GROUPS as $groupAbilities) {
            $grouped = [...$grouped, ...array_keys($groupAbilities)];
        }
        self::assertEqualsCanonicalizing(TokenAbilities::ALL, $grouped);
    }

    /**
     * @param array<string, bool> $abilities
     */
    #[DataProvider('withoutAbilities')]
    public function testATokenNeedsAtLeastOneAbility(array $abilities): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $component = $this->manager($client, $user)->set('name', 'API Token')->set('abilities', $abilities);

        $client->catchExceptions(true);
        $component->call('createApiToken');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('At least one ability must be selected.', (string) $client->getResponse()->getContent());
        self::assertCount(0, self::tokens($user));
    }

    /**
     * @return iterable<string, array{array<string, bool>}>
     */
    public static function withoutAbilities(): iterable
    {
        yield 'empty' => [[]];
        yield 'all off' => [['view-backup-destinations' => false, 'create-backup-tasks' => false, 'manage-tags' => false]];
    }

    public function testATokenNeedsAName(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $this->expectException(UnprocessableEntityHttpException::class);

        try {
            $this->manager($client, $user)->set('abilities', ['manage-tags' => true])->call('createApiToken');
        } finally {
            self::assertCount(0, self::tokens($user));
        }
    }

    public function testATokenCanBeRevoked(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $token = self::tokenFor($user, 'Test Token');

        $component = $this->manager($client, $user)
            ->call('confirmApiTokenDeletion', ['tokenId' => $token->getId()]);
        self::assertSame($token->getId(), self::apiTokens($component)->apiTokenIdBeingDeleted);
        self::assertSame([['open-modal', 'confirm-api-token-deletion']], self::dispatchedModalEvents($component->render()));
        self::assertStringContainsString('Test Token', $component->render()->crawler()->filter('[data-modal-name-value="confirm-api-token-deletion"]')->text());

        $component->call('deleteApiToken');

        self::assertCount(0, self::tokens($user));
        self::assertNull(self::apiTokens($component)->apiTokenIdBeingDeleted);
        self::assertSame(['type' => 'success', 'message' => 'API Token has been revoked.'], self::dispatchedToast($component->render()));
    }

    public function testTheTokenOfAnotherUserCannotBeRevoked(): void
    {
        $client = self::createClient();
        $token = self::tokenFor(UserFactory::createOne(), 'Other Token');

        $this->manager($client, UserFactory::createOne())
            ->call('confirmApiTokenDeletion', ['tokenId' => $token->getId()])
            ->call('deleteApiToken');

        self::assertCount(1, PersonalAccessTokenFactory::all());
    }

    public function testSelectAndDeselectAllAbilities(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, UserFactory::createOne())->call('selectAllAbilities');
        self::assertSame(array_fill_keys(TokenAbilities::ALL, true), self::apiTokens($component)->abilities);
        self::assertSame(['type' => 'info', 'message' => 'Selected all token abilities.'], self::dispatchedToast($component->render()));

        $component->call('deselectAllAbilities');
        self::assertSame(array_fill_keys(TokenAbilities::ALL, false), self::apiTokens($component)->abilities);
        self::assertSame(['type' => 'info', 'message' => 'Deselected all token abilities.'], self::dispatchedToast($component->render()));
    }

    public function testTheAbilitiesOfATokenCanBeViewed(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $token = self::tokenFor($user, 'Test Token', ['view-backup-destinations']);

        $component = $this->manager($client, $user)->call('viewTokenAbilities', ['tokenId' => $token->getId()]);

        self::assertSame($token->getId(), self::apiTokens($component)->viewingTokenId);
        self::assertSame([['open-modal', 'view-token-abilities']], self::dispatchedModalEvents($component->render()));
        $crawler = $component->render()->crawler();
        self::assertSame('yes', $crawler->filter('[data-ability="view-backup-destinations"]')->attr('data-granted'));
        self::assertSame('no', $crawler->filter('[data-ability="manage-tags"]')->attr('data-granted'));
    }

    public function testTheTokenListShowsTheTokens(): void
    {
        self::mockTime('2024-06-12 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();
        self::tokenFor($user, 'Test Token');
        self::tokenFor($user, 'Expiring Token', expiresAt: new \DateTimeImmutable('2024-06-15 12:00:00'));

        $crawler = $this->manager($client, $user)->render()->crawler();

        self::assertStringContainsString('Test Token', $crawler->text());
        self::assertStringContainsString('Never', $crawler->filter('[data-token]')->first()->text());
        self::assertStringContainsString('3d 2h from now', $crawler->text());
        self::assertCount(1, $crawler->filter('.bg-yellow-100'));
    }

    public function testAGroupCanBeExpandedAndCollapsed(): void
    {
        $client = self::createClient();

        $component = $this->manager($client, UserFactory::createOne())->call('toggleGroup', ['group' => 'General']);
        self::assertTrue(self::apiTokens($component)->expandedGroups['General']);
        self::assertStringNotContainsString('hidden', (string) $component->render()->crawler()->filter('[data-group="General"]')->attr('class'));

        $component->call('toggleGroup', ['group' => 'General']);
        self::assertFalse(self::apiTokens($component)->expandedGroups['General']);
    }

    public function testATokenCanHaveACustomExpirationDate(): void
    {
        self::mockTime('2024-06-12 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();

        $this->manager($client, $user)
            ->set('name', 'Custom Expiration Token')
            ->set('abilities', ['view-backup-destinations' => true])
            ->set('expirationOption', 'custom')
            ->set('customExpirationDate', '2024-09-12')
            ->call('createApiToken');

        self::assertSame('2024-09-12', self::tokens($user)[0]->getExpiresAt()?->format('Y-m-d'));
    }

    #[DataProvider('invalidCustomDates')]
    public function testAnInvalidCustomExpirationDateIsRefused(?string $date, string $message): void
    {
        self::mockTime('2024-06-12 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();
        $component = $this->manager($client, $user)
            ->set('name', 'Invalid Expiration Token')
            ->set('abilities', ['view-backup-destinations' => true])
            ->set('expirationOption', 'custom')
            ->set('customExpirationDate', $date);

        $client->catchExceptions(true);
        $component->call('createApiToken');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, (string) $client->getResponse()->getContent());
        self::assertCount(0, self::tokens($user));
    }

    /**
     * @return iterable<string, array{string|null, string}>
     */
    public static function invalidCustomDates(): iterable
    {
        yield 'missing' => [null, 'The custom expiration date field is required when expiration option is custom.'];
        yield 'yesterday' => ['2024-06-11', 'The custom expiration date field must be a date after today.'];
        yield 'in six years' => ['2030-06-12', 'The custom expiration date field must be a date before 2029-06-12.'];
    }

    #[DataProvider('expirationOptions')]
    public function testATokenCanUseAPredefinedExpiration(string $option, ?string $expected): void
    {
        self::mockTime('2024-06-12 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();

        $this->manager($client, $user)
            ->set('name', 'Token with '.$option.' expiration')
            ->set('abilities', ['view-backup-destinations' => true])
            ->set('expirationOption', $option)
            ->call('createApiToken');

        $token = self::tokens($user)[0];
        self::assertSame('Token with '.$option.' expiration', $token->getName());
        self::assertSame($expected, $token->getExpiresAt()?->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function expirationOptions(): iterable
    {
        yield '1 month' => ['1_month', '2024-07-12'];
        yield '6 months' => ['6_months', '2024-12-12'];
        yield '1 year' => ['1_year', '2025-06-12'];
        yield 'never' => ['never', null];
    }

    private function manager(KernelBrowser $client, User $user): TestLiveComponent
    {
        return $this->createLiveComponent('Profile:ApiTokenManager', client: $client)->actingAs($user);
    }

    private static function apiTokens(TestLiveComponent $component): ApiTokenManager
    {
        $manager = $component->component();
        self::assertInstanceOf(ApiTokenManager::class, $manager);

        return $manager;
    }

    /**
     * @param list<string> $abilities
     */
    private static function tokenFor(User $user, string $name, array $abilities = ['view-backup-destinations'], ?\DateTimeImmutable $expiresAt = null): PersonalAccessToken
    {
        return PersonalAccessTokenFactory::createOne([
            'tokenableId' => $user->getId(),
            'name' => $name,
            'abilities' => json_encode($abilities, \JSON_THROW_ON_ERROR),
            'expiresAt' => $expiresAt,
        ]);
    }

    /**
     * @return list<PersonalAccessToken>
     */
    private static function tokens(User $user): array
    {
        return PersonalAccessTokenFactory::repository()->findBy(['tokenableId' => $user->getId()], ['id' => 'ASC']);
    }
}
