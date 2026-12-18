<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Entity\User;
use App\Tests\Controller\Ui\BrowserEventsTrait;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use App\Twig\Components\Profile\DeleteAccountForm;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Page du profil, mot de passe et suppression du compte (ProfileTest, PasswordUpdateTest).
 */
final class ProfileTest extends WebTestCase
{
    use BrowserEventsTrait;
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile');
        self::assertResponseRedirects('/login');
        $client->request('GET', '/profile/remove');
        self::assertResponseRedirects('/login');
    }

    public function testTheProfilePageShowsTheProfileAndPasswordForms(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Customize your account information and preferences.');
        self::assertSelectorTextContains('body', 'Ensure your account is using a long, random password to stay secure.');
    }

    public function testTheDeletePageIsDisplayed(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/remove');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Please review the consequences of account deletion before proceeding.');
    }

    public function testProfileInformationCanBeUpdated(): void
    {
        self::mockTime('2024-06-12 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne(['emailVerifiedAt' => new \DateTimeImmutable('2024-01-01')]);
        $destination = BackupDestinationFactory::createOne(['user' => $user]);

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);
        $component->submitForm(['profile' => self::values($user, [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'gravatarEmail' => 'gravatar@example.com',
            'timezone' => 'America/New_York',
            'language' => 'de',
            'preferredBackupDestination' => (string) $destination->getId(),
            'paginationCount' => '50',
            'receivingWeeklySummaryEmail' => '1',
        ])], 'save');

        $user = self::reload($user);
        self::assertSame('Test User', $user->getName());
        self::assertSame('test@example.com', $user->getEmail());
        self::assertSame('gravatar@example.com', $user->getGravatarEmail());
        self::assertSame('America/New_York', $user->getTimezone());
        self::assertSame('de', $user->getLanguage());
        self::assertSame($destination->getId(), $user->getPreferredBackupDestination()?->getId());
        self::assertSame(50, $user->getPaginationCount());
        self::assertNull($user->getEmailVerifiedAt());
        self::assertNotNull($user->getWeeklySummaryOptInAt());
        self::assertResponseRedirects('/profile');
    }

    public function testANewInterfaceLanguageReloadsThePageInThatLanguage(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['language' => 'en']);

        $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user)
            ->submitForm(['profile' => self::values($user, ['language' => 'fr'])], 'save');

        self::assertResponseRedirects('/profile');
        $client->followRedirect();
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorTextContains('body', 'Les informations du profil ont été enregistrées.');
    }

    public function testTheSameInterfaceLanguageKeepsThePage(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['language' => 'en']);

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);
        $component->submitForm(['profile' => self::values($user, ['name' => 'Ada'])], 'save');

        self::assertResponseIsSuccessful();
        self::assertSame(['type' => 'success', 'message' => 'Profile details saved.'], self::dispatchedToast($component->render()));
    }

    public function testTheLanguageCanBeKeptForEmailsOnly(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['language' => 'en']);

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);
        $crawler = $component->render()->crawler();
        self::assertSame(['en', 'fr', 'it', 'de'], $crawler->filter('#profile_language option')->each(static fn ($option): ?string => $option->attr('value')));
        self::assertCount(1, $crawler->filter('#profile_languageForInterface[checked]'));

        $component->submitForm(['profile' => self::values($user, ['language' => 'fr', 'languageForInterface' => null])], 'save');

        $user = self::reload($user);
        self::assertSame('fr', $user->getLanguage());
        self::assertFalse($user->usesLanguageForInterface());
        self::assertSame('en', $user->getInterfaceLanguage());
    }

    public function testDanishIsNoLongerOffered(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);

        self::expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['profile' => self::values($user, ['language' => 'da'])], 'save'), 'The selected language is invalid.');
    }

    public function testTheEmailVerificationIsKeptWhenTheEmailDoesNotChange(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['emailVerifiedAt' => new \DateTimeImmutable('2024-01-01')]);

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);
        $component->submitForm(['profile' => self::values($user, ['name' => 'Test User', 'paginationCount' => '50'])], 'save');

        self::assertNotNull(self::reload($user)->getEmailVerifiedAt());
    }

    public function testTheWeeklySummaryCanBeTurnedOff(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['weeklySummaryOptInAt' => new \DateTimeImmutable('2024-01-01')]);

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);
        $component->submitForm(['profile' => self::values($user, ['receivingWeeklySummaryEmail' => null])], 'save');

        self::assertNull(self::reload($user)->getWeeklySummaryOptInAt());
    }

    public function testThePreferredBackupDestinationCanBeEmpty(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);
        $component->submitForm(['profile' => self::values($user, ['preferredBackupDestination' => ''])], 'save');

        self::assertNull(self::reload($user)->getPreferredBackupDestination());
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function invalidProfiles(): iterable
    {
        yield 'timezone' => [['timezone' => 'Invalid/Timezone'], 'The selected timezone is invalid.'];
        yield 'missing destination' => [['preferredBackupDestination' => '999'], 'The selected preferred backup destination id is invalid.'];
        yield 'language' => [['language' => 'invalid_language'], 'The selected language is invalid.'];
        yield 'gravatar email' => [['gravatarEmail' => 'not-an-email'], 'Please enter a valid email address for Gravatar.'];
        yield 'pagination not allowed' => [['paginationCount' => '25'], 'The pagination count must be 15, 30, 50, or 100.'];
        yield 'pagination below 1' => [['paginationCount' => '0'], 'The pagination count must be 15, 30, 50, or 100.'];
        yield 'pagination above 100' => [['paginationCount' => '150'], 'The pagination count must be 15, 30, 50, or 100.'];
        yield 'name' => [['name' => ''], 'Please enter a name.'];
        yield 'email' => [['email' => 'not-an-email'], 'Please enter a valid email address.'];
    }

    /**
     * @param array<string, string> $changes
     */
    #[DataProvider('invalidProfiles')]
    public function testInvalidProfilesAreRefused(array $changes, string $message): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['gravatarEmail' => 'test@example.com']);

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);

        self::expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['profile' => self::values($user, $changes)], 'save'), $message);
        $reloaded = self::reload($user);
        self::assertSame('test@example.com', $reloaded->getGravatarEmail());
        self::assertSame('en', $reloaded->getLanguage());
        self::assertNull($reloaded->getPreferredBackupDestination());
    }

    public function testTheDestinationOfAnotherUserIsRefused(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        $destination = BackupDestinationFactory::createOne();

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);

        self::expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['profile' => self::values($user, ['preferredBackupDestination' => (string) $destination->getId()])], 'save'), 'The selected preferred backup destination id is invalid.');
        self::assertNull(self::reload($user)->getPreferredBackupDestination());
    }

    public function testTheEmailOfAnotherUserIsRefused(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne();
        UserFactory::createOne(['email' => 'taken@example.com']);

        $component = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user);

        self::expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['profile' => self::values($user, ['email' => 'taken@example.com'])], 'save'), 'The email has already been taken.');
    }

    public function testTheFormShowsThePaginationOptionsAndTheLocalizedSummaryDates(): void
    {
        self::mockTime('2024-06-12 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne(['language' => 'de']);

        $crawler = $this->createLiveComponent('Profile:ProfileForm', client: $client)->actingAs($user)->render()->crawler();

        self::assertSame(['15 per page', '30 per page', '50 per page', '100 per page'], $crawler->filter('#profile_paginationCount option')->each(static fn ($option): string => $option->text()));
        self::assertStringContainsString('Montag 10.', $crawler->text());
        self::assertStringContainsString('Freitag 7.', $crawler->text());
        self::assertCount(0, $crawler->filter('#profile_preferredBackupDestination'));
    }

    public function testThePasswordCanBeUpdated(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();

        $component = $this->createLiveComponent('Profile:PasswordForm', client: $client)->actingAs($user);
        $component->submitForm(['change_password' => ['currentPassword' => 'password', 'plainPassword' => ['first' => 'new-password', 'second' => 'new-password']]], 'save');

        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid(self::reload($user), 'new-password'));
    }

    public function testTheCurrentPasswordMustBeCorrectToUpdateThePassword(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();

        $component = $this->createLiveComponent('Profile:PasswordForm', client: $client)->actingAs($user);

        self::expectValidationError(fn (): \Symfony\UX\LiveComponent\Test\TestLiveComponent => $component->submitForm(['change_password' => ['currentPassword' => 'wrong-password', 'plainPassword' => ['first' => 'new-password', 'second' => 'new-password']]], 'save'), 'The password you have entered is incorrect. Please try again.');
        self::assertTrue(self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid(self::reload($user), 'password'));
    }

    public function testAUserCanDeleteTheirAccount(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();
        $email = $user->getEmail();

        $component = $this->createLiveComponent('Profile:DeleteAccountForm', client: $client)->actingAs($user);
        $component->call('proceedToEligibilityCheck')->call('proceedToFinalConfirmation')->set('confirmationPassword', 'password')->call('deleteUser');

        self::assertResponseRedirects('/');
        self::assertQueuedEmailCount(1);
        $message = self::getMailerMessage();
        self::assertNotNull($message);
        self::assertEmailAddressContains($message, 'To', $email);
        UserFactory::assert()->notExists(['email' => $email]);
    }

    public function testTheCorrectPasswordIsNeededToDeleteTheAccount(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();

        $component = $this->createLiveComponent('Profile:DeleteAccountForm', client: $client)->actingAs($user);
        $component->call('proceedToEligibilityCheck')->call('proceedToFinalConfirmation')->set('confirmationPassword', 'wrong-password');

        $client->catchExceptions(true);
        $component->call('deleteUser');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('The password is incorrect.', (string) $client->getResponse()->getContent());
        self::assertQueuedEmailCount(0);
        UserFactory::assert()->exists(['email' => $user->getEmail()]);
    }

    public function testAUserWithoutPasswordCannotStartTheDeletion(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['password' => null]);

        $component = $this->createLiveComponent('Profile:DeleteAccountForm', client: $client)->actingAs($user);

        self::assertStringContainsString('Account Deletion Requires Password', $component->render()->crawler()->text());
        $component->call('proceedToEligibilityCheck');
        self::assertSame('notice', self::deleteForm($component)->currentView);
    }

    public function testAUserWithResourcesCannotReachTheFinalConfirmation(): void
    {
        $client = self::createClient();
        $user = self::userWithPassword();
        BackupTaskFactory::createOne(['user' => $user]);
        RemoteServerFactory::createOne(['user' => $user]);
        BackupDestinationFactory::createOne(['user' => $user]);

        $component = $this->createLiveComponent('Profile:DeleteAccountForm', client: $client)->actingAs($user);
        $component->call('proceedToEligibilityCheck');
        self::assertSame('eligibility', self::deleteForm($component)->currentView);
        $component->call('proceedToFinalConfirmation');

        self::assertSame('eligibility', self::deleteForm($component)->currentView);
        $crawler = $component->render()->crawler();
        self::assertStringContainsString('Ineligible Account', $crawler->text());
        foreach (['backupTasks' => 'Backup Tasks', 'remoteServers' => 'Remote Servers', 'backupDestinations' => 'Backup Destinations'] as $key => $label) {
            $item = $crawler->filter(\sprintf('[data-summary="%s"]', $key));
            self::assertStringContainsString($label, $item->text());
            self::assertStringContainsString('1', $item->filter('span.font-semibold')->text());
        }
    }

    public function testAnEligibleUserReachesTheFinalConfirmation(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('Profile:DeleteAccountForm', client: $client)->actingAs(self::userWithPassword());

        $component->call('proceedToEligibilityCheck')->call('proceedToFinalConfirmation');

        self::assertSame('final-confirmation', self::deleteForm($component)->currentView);
    }

    private static function deleteForm(TestLiveComponent $component): DeleteAccountForm
    {
        $form = $component->component();
        self::assertInstanceOf(DeleteAccountForm::class, $form);

        return $form;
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

    /**
     * Valeurs actuelles du profil, avec les changements. Une case décochée vaut null, comme
     * dans les requêtes Live.
     *
     * @param array<string, string|null> $changes
     *
     * @return array<string, string|null>
     */
    private static function values(User $user, array $changes = []): array
    {
        return $changes + [
            'name' => $user->getName(),
            'email' => $user->getEmail(),
            'gravatarEmail' => (string) $user->getGravatarEmail(),
            'timezone' => $user->getTimezone(),
            'language' => $user->getLanguage(),
            'preferredBackupDestination' => '',
            'paginationCount' => (string) $user->getPaginationCount(),
            'receivingWeeklySummaryEmail' => '1',
            'languageForInterface' => '1',
        ];
    }

    private static function expectValidationError(callable $submit, string $message): void
    {
        try {
            $submit();
            self::fail('Le formulaire aurait dû être refusé.');
        } catch (UnprocessableEntityHttpException $exception) {
            self::assertStringContainsString($message, $exception->getMessage());
        }
    }
}
