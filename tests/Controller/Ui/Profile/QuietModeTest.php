<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Profile;

use App\Entity\User;
use App\Tests\Controller\Ui\BrowserEventsTrait;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Mode silencieux du profil (QuietModeTest de Laravel).
 */
final class QuietModeTest extends WebTestCase
{
    use BrowserEventsTrait;
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/profile/quiet-mode');

        self::assertResponseRedirects('/login');
    }

    public function testThePageShowsTheComponent(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/profile/quiet-mode');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-live-name-value="Profile:QuietModeManager"]');
        self::assertSelectorTextContains('[data-quiet-mode-status]', 'Currently not using quiet mode.');
    }

    public function testQuietModeCanBeEnabled(): void
    {
        self::mockTime('2024-03-15 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();

        $component = $this->createLiveComponent('Profile:QuietModeManager', client: $client)->actingAs($user);
        $component->set('quietUntilDate', '2024-03-20')->call('enableQuietMode');

        self::assertSame('2024-03-20 23:59:59', $this->reload($user)->getQuietUntil()?->format('Y-m-d H:i:s'));
        self::assertSame(['type' => 'success', 'message' => 'Shh... Quiet Mode activated! You\'ll have peace until Wednesday, March 20.'], self::dispatchedToast($component->render()));
        self::assertStringContainsString('Active for 5 more days (until Wednesday, March 20th)', (string) $component->render());
    }

    public function testQuietModeCanBeDisabled(): void
    {
        $client = self::createClient();
        $user = UserFactory::createOne(['quietUntil' => new \DateTimeImmutable('+5 days')]);

        $component = $this->createLiveComponent('Profile:QuietModeManager', client: $client)->actingAs($user);
        $component->call('disableQuietMode');

        self::assertNull($this->reload($user)->getQuietUntil());
        self::assertSame(['type' => 'success', 'message' => 'Welcome back! Quiet Mode is now off.'], self::dispatchedToast($component->render()));
    }

    public function testQuietModeCannotBeEnabledWithAPastDateOrToday(): void
    {
        self::mockTime('2024-03-15 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne();

        foreach (['2024-03-14', '2024-03-15'] as $date) {
            $component = $this->createLiveComponent('Profile:QuietModeManager', client: $client)->actingAs($user);
            $component->set('quietUntilDate', $date)->call('enableQuietMode');

            self::assertStringContainsString('The quiet mode end date must be after today.', (string) $component->render(), $date);
        }
        self::assertNull($this->reload($user)->getQuietUntil());
    }

    public function testADateIsRequired(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('Profile:QuietModeManager', client: $client)->actingAs(UserFactory::createOne());

        $component->call('enableQuietMode');

        self::assertStringContainsString('Please specify the duration for which notifications should be silenced.', (string) $component->render());
        $component->set('quietUntilDate', 'next week')->call('enableQuietMode');
        self::assertStringContainsString('The quiet until date field must be a valid date.', (string) $component->render());
    }

    public function testASuggestedDurationFillsTheDate(): void
    {
        self::mockTime('2024-03-15 10:00:00');
        $client = self::createClient();
        $component = $this->createLiveComponent('Profile:QuietModeManager', client: $client)->actingAs(UserFactory::createOne());

        $component->call('selectSuggestedDate', ['days' => 14]);

        self::assertStringContainsString('value="2024-03-29"', (string) $component->render());
    }

    public function testTheLastDayIsShownAsEndingToday(): void
    {
        self::mockTime('2024-03-15 10:00:00');
        $client = self::createClient();
        $user = UserFactory::createOne(['quietUntil' => new \DateTimeImmutable('2024-03-15 23:59:59')]);
        $client->loginUser($user);

        $client->request('GET', '/profile/quiet-mode');

        self::assertSelectorTextContains('[data-quiet-mode-status]', 'Ending today (Friday, March 15th)');
    }

    public function testTheQuestionsCanBeShown(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('Profile:QuietModeManager', client: $client)->actingAs(UserFactory::createOne());

        self::assertStringNotContainsString('Can I end Quiet Mode early?', (string) $component->render());
        $component->call('toggleFaq');
        self::assertStringContainsString('Can I end Quiet Mode early?', (string) $component->render());
    }

    private function reload(User $user): User
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        return $entityManager->find(User::class, $user->getId()) ?? throw new \LogicException('Utilisateur introuvable.');
    }
}
