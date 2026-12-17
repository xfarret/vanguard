<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Admin;

use App\Entity\User;
use App\Entity\UserSuspension;
use App\Tests\Controller\Ui\BrowserEventsTrait;
use App\Tests\Factory\UserFactory;
use App\Tests\Factory\UserSuspensionFactory;
use App\Twig\Components\Admin\UserRow;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Utilisateurs et suspensions (UserPageRenderTest, SuspendUserTest, UnsuspendUserTest).
 */
final class UsersTest extends WebTestCase
{
    use BrowserEventsTrait;
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        self::mockTime('2024-03-15 10:00:00');
    }

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $this->client->request('GET', '/admin/users');

        self::assertResponseRedirects('/login');
    }

    public function testUsersGetANotFoundPage(): void
    {
        $this->client->loginUser(UserFactory::createOne());

        $this->client->request('GET', '/admin/users');

        self::assertResponseStatusCodeSame(404);
    }

    public function testAdministratorsSeeTheUsers(): void
    {
        UserFactory::createOne(['name' => 'Ada Lovelace']);
        UserSuspensionFactory::createOne(['user' => UserFactory::createOne(['name' => 'Suspended Sam'])]);
        $this->client->loginUser(self::admin());

        $crawler = $this->client->request('GET', '/admin/users');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'A list of users that have created accounts on this instance.');
        self::assertSelectorTextContains('body', 'Ada Lovelace');
        self::assertSelectorTextContains('body', 'Suspended Sam');
        self::assertCount(1, $crawler->filter('[data-modal-trigger-name-param^="unsuspend-user-modal-"]'));
        self::assertCount(1, $crawler->filter('[data-modal-trigger-name-param^="suspend-user-modal-"]'));
        self::assertCount(3, $crawler->filter('[data-modal-trigger-name-param^="suspension-history-modal-"]'));
    }

    public function testUsersCannotCallTheComponent(): void
    {
        $component = $this->createLiveComponent('Admin:UserRow', ['user' => UserFactory::createOne()], $this->client)->actingAs(UserFactory::createOne());

        $this->expectException(NotFoundHttpException::class);
        $component->set('suspensionReason', 'Harassment')->call('suspend');
    }

    public function testAUserCanBeSuspendedTemporarily(): void
    {
        $admin = self::admin();
        $user = UserFactory::createOne();

        $component = $this->row($user, $admin)
            ->set('suspensionReason', 'Harassment')
            ->set('suspendUntil', '2024-03-16')
            ->set('privateNote', 'Blah blah!')
            ->set('notifyUserWhenSuspensionHasBeenLifted', true)
            ->call('suspend');

        $suspension = self::onlySuspensionOf($user);
        self::assertSame($admin->getId(), $suspension->getAdmin()?->getId());
        self::assertSame('Harassment', $suspension->getSuspendedReason());
        self::assertSame('Blah blah!', $suspension->getPrivateNote());
        self::assertSame('2024-03-16 00:00:00', $suspension->getSuspendedUntil()?->format('Y-m-d H:i:s'));
        self::assertSame('2024-03-16', $suspension->getNotifyUserUponSuspensionBeingLiftedAt()?->format('Y-m-d'));
        self::assertSame(['type' => 'success', 'message' => 'User has been suspended.'], self::dispatchedToast($component->render()));
        self::assertContains(['event' => 'close-modal', 'payload' => ['name' => 'suspend-user-modal-'.$user->getId()]], self::browserEvents($component));
        self::assertStringContainsString('Suspended', $component->render()->crawler()->filter('.col-span-3')->eq(1)->text());
    }

    public function testAUserCanBeSuspendedPermanently(): void
    {
        $admin = self::admin();
        $user = UserFactory::createOne();

        $this->row($user, $admin)
            ->set('suspensionReason', 'Harassment')
            ->set('permanentlySuspend', true)
            ->set('privateNote', 'Blah blah!')
            ->call('suspend');

        $suspension = self::onlySuspensionOf($user);
        self::assertNull($suspension->getSuspendedUntil());
        self::assertSame('2024-03-15 10:00:00', $suspension->getSuspendedAt()?->format('Y-m-d H:i:s'));
        self::assertNull($suspension->getNotifyUserUponSuspensionBeingLiftedAt());
    }

    public function testAnAdministratorCannotBeSuspended(): void
    {
        $component = $this->row(UserFactory::createOne(['email' => 'root@example.com']), self::admin())
            ->set('suspensionReason', 'Harassment')
            ->set('permanentlySuspend', true)
            ->call('suspend');

        self::assertSame(['type' => 'error', 'message' => 'Unable to suspend user.'], self::dispatchedToast($component->render()));
        UserSuspensionFactory::assert()->empty();
    }

    public function testASuspendedUserCannotBeSuspendedAgain(): void
    {
        $user = UserFactory::createOne();
        UserSuspensionFactory::createOne(['user' => $user]);

        $component = $this->row($user, self::admin())
            ->set('suspensionReason', 'Harassment')
            ->call('suspend');

        self::assertSame(['type' => 'error', 'message' => 'Unable to suspend user.'], self::dispatchedToast($component->render()));
        UserSuspensionFactory::assert()->count(1);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidSuspensions(): iterable
    {
        yield 'no reason' => [['suspendUntil' => '2024-03-16'], 'suspensionReason', 'Please specify a reason.'];
        yield 'invalid reason' => [['suspensionReason' => 'InvalidReason', 'suspendUntil' => '2024-03-16'], 'suspensionReason', 'Please select a valid reason.'];
        yield 'no end date' => [['suspensionReason' => 'Harassment', 'suspendUntil' => ''], 'suspendUntil', 'Please specify an end date for the suspension.'];
        yield 'end date in the past' => [['suspensionReason' => 'Harassment', 'suspendUntil' => '2024-03-14'], 'suspendUntil', 'The suspension end date must be today or in the future.'];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('invalidSuspensions')]
    public function testInvalidSuspensionsAreRefused(array $values, string $field, string $message): void
    {
        $user = UserFactory::createOne();
        $component = $this->row($user, self::admin());
        foreach ($values as $name => $value) {
            $component->set($name, $value);
        }

        $row = self::userRow($component);
        $row->validate(throw: false);
        self::assertSame($message, (string) $row->getError($field)?->getMessage());

        try {
            $component->call('suspend');
            self::fail('La suspension aurait dû être refusée.');
        } catch (UnprocessableEntityHttpException) {
            UserSuspensionFactory::assert()->empty();
        }
    }

    public function testTodayIsAValidEndDate(): void
    {
        $user = UserFactory::createOne();

        $this->row($user, self::admin())->set('suspensionReason', 'Bot')->set('suspendUntil', '2024-03-15')->call('suspend');

        self::assertSame('2024-03-15', self::onlySuspensionOf($user)->getSuspendedUntil()?->format('Y-m-d'));
    }

    public function testATemporarySuspensionWithoutNotification(): void
    {
        $user = UserFactory::createOne();

        $this->row($user, self::admin())
            ->set('suspensionReason', 'Harassment')
            ->set('suspendUntil', '2024-03-16')
            ->set('notifyUserWhenSuspensionHasBeenLifted', false)
            ->call('suspend');

        self::assertNull(self::onlySuspensionOf($user)->getNotifyUserUponSuspensionBeingLiftedAt());
    }

    public function testLeavingPermanentSuspensionProposesTomorrow(): void
    {
        $component = $this->row(UserFactory::createOne(), self::admin())
            ->set('permanentlySuspend', true)
            ->set('suspendUntil', '');

        $component->set('permanentlySuspend', false);

        self::assertSame('2024-03-16', self::userRow($component)->suspendUntil);
    }

    public function testASuspendedUserCanBeUnsuspended(): void
    {
        $admin = self::admin();
        $user = UserFactory::createOne();
        $suspension = UserSuspensionFactory::createOne(['user' => $user, 'suspendedUntil' => null]);

        $component = $this->row($user, $admin)->set('unsuspensionNote', 'Hello world!')->call('unsuspend');

        $lifted = self::onlySuspensionOf($user);
        self::assertSame($suspension->getId(), $lifted->getId());
        self::assertSame('Hello world!', $lifted->getUnsuspensionNote());
        self::assertSame($admin->getId(), $lifted->getLiftedByAdmin()?->getId());
        self::assertSame('2024-03-15 10:00:00', $lifted->getLiftedAt()?->format('Y-m-d H:i:s'));
        self::assertSame(['type' => 'success', 'message' => 'User has been unsuspended successfully.'], self::dispatchedToast($component->render()));
        self::assertContains(['event' => 'close-modal', 'payload' => ['name' => 'unsuspend-user-modal-'.$user->getId()]], self::browserEvents($component));
        self::assertEmailCount(0);
    }

    public function testAUserThatIsNotSuspendedCannotBeUnsuspended(): void
    {
        $user = UserFactory::createOne();

        $component = $this->row($user, self::admin())->call('unsuspend');

        self::assertSame(['type' => 'error', 'message' => 'Unable to unsuspend user - not currently suspended.'], self::dispatchedToast($component->render()));
        self::assertContains(['event' => 'close-modal', 'payload' => ['name' => 'unsuspend-user-modal-'.$user->getId()]], self::browserEvents($component));
    }

    public function testTheHistoryListsEverySuspension(): void
    {
        $admin = self::admin();
        $user = UserFactory::createOne();
        UserSuspensionFactory::createOne(['user' => $user, 'admin' => $admin, 'suspendedReason' => 'Bot', 'suspendedAt' => new \DateTimeImmutable('2024-01-10'), 'liftedAt' => new \DateTimeImmutable('2024-01-12'), 'unsuspensionNote' => 'Mistake']);
        UserSuspensionFactory::createOne(['user' => $user, 'suspendedReason' => 'Harassment', 'suspendedAt' => new \DateTimeImmutable('2024-03-01')]);

        $text = $this->row($user, $admin)->render()->crawler()->text();

        self::assertStringContainsString('Account Currently Suspended', $text);
        self::assertStringContainsString('Total suspensions: 2', $text);
        self::assertStringContainsString('Mistake', $text);
        self::assertStringContainsString('Suspended by: '.$admin->getName(), $text);
        self::assertStringContainsString('Suspended by: System', $text);
    }

    private function row(User $user, User $admin): TestLiveComponent
    {
        return $this->createLiveComponent('Admin:UserRow', ['user' => $user], $this->client)->actingAs($admin);
    }

    private static function userRow(TestLiveComponent $component): UserRow
    {
        $row = $component->component();
        self::assertInstanceOf(UserRow::class, $row);

        return $row;
    }

    private static function admin(): User
    {
        return UserFactory::findOrCreate(['email' => 'admin@example.com']);
    }

    private static function onlySuspensionOf(User $user): UserSuspension
    {
        $suspensions = UserSuspensionFactory::findBy(['user' => $user]);
        self::assertCount(1, $suspensions);

        return $suspensions[0];
    }

    /**
     * @return list<mixed>
     */
    private static function browserEvents(TestLiveComponent $component): array
    {
        $events = json_decode((string) $component->render()->crawler()->filter('[data-live-name-value]')->attr('data-live-events-to-dispatch-value'), true);

        return \is_array($events) ? array_values($events) : [];
    }
}
