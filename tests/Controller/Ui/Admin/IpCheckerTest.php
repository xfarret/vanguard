<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui\Admin;

use App\Entity\User;
use App\Tests\Factory\UserFactory;
use App\Twig\Components\Admin\IpChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Vérificateur d'IP (IPCheckerPageRenderTest, IPCheckerTest).
 */
final class IpCheckerTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    public function testGuestsAreRedirectedToTheLoginPage(): void
    {
        $client = self::createClient();

        $client->request('GET', '/admin/ip-checker');

        self::assertResponseRedirects('/login');
    }

    public function testUsersGetANotFoundPage(): void
    {
        $client = self::createClient();
        $client->loginUser(UserFactory::createOne());

        $client->request('GET', '/admin/ip-checker');

        self::assertResponseStatusCodeSame(404);
    }

    public function testUsersCannotCallTheComponent(): void
    {
        $client = self::createClient();
        $component = $this->createLiveComponent('Admin:IpChecker', client: $client)->actingAs(UserFactory::createOne());

        $this->expectException(NotFoundHttpException::class);
        $component->set('ipAddress', '192.168.1.1')->call('check');
    }

    public function testAdministratorsCanRenderThePage(): void
    {
        $client = self::createClient();
        $client->loginUser(self::admin());

        $client->request('GET', '/admin/ip-checker');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Quickly check an IP Address against users in the system.');
    }

    /**
     * @return iterable<array{string, string}>
     */
    public static function invalidAddresses(): iterable
    {
        yield ['invalid-ip', 'This is not a valid IP address.'];
        yield ['', 'Please enter an IP address to analyze.'];
        yield ['2001:db8::1', 'This is not a valid IP address.'];
    }

    #[DataProvider('invalidAddresses')]
    public function testTheAddressMustBeAnIpv4Address(string $address, string $message): void
    {
        $client = self::createClient();
        $component = $this->checker($client)->set('ipAddress', $address);

        $checker = self::ipChecker($component);
        $checker->validate(throw: false);
        self::assertSame($message, (string) $checker->getError('ipAddress')?->getMessage());

        $this->expectException(UnprocessableEntityHttpException::class);
        $component->call('check');
    }

    public function testItFindsUsersByRegistrationIp(): void
    {
        $client = self::createClient();
        self::user('192.168.1.1', '10.0.0.1');
        self::user('192.168.1.1', '10.0.0.2');
        self::user('10.0.0.3', '10.0.0.3');
        $component = $this->checker($client);

        $component->set('ipAddress', '192.168.1.1')->call('updateSearchType', ['type' => 'registration'])->call('check');

        self::assertTrue(self::ipChecker($component)->isChecked());
        self::assertCount(2, self::ipChecker($component)->getResults());
    }

    public function testItFindsUsersByLoginIp(): void
    {
        $client = self::createClient();
        self::user('192.168.1.1', '10.0.0.1');
        self::user('192.168.1.2', '10.0.0.1');
        self::user('10.0.0.3', '10.0.0.3');
        $component = $this->checker($client);

        $component->set('ipAddress', '10.0.0.1')->call('updateSearchType', ['type' => 'login'])->call('check');

        self::assertCount(2, self::ipChecker($component)->getResults());
    }

    public function testItFindsUsersByEitherIpWhenSearchingBoth(): void
    {
        $client = self::createClient();
        self::user('192.168.1.1', '10.0.0.1');
        self::user('192.168.1.1', '10.0.0.2');
        self::user('10.0.0.3', '192.168.1.1');
        $component = $this->checker($client);

        $component->set('ipAddress', '192.168.1.1')->call('check');

        self::assertCount(3, self::ipChecker($component)->getResults());
        self::assertStringContainsString('Found 3 user(s) associated with the IP Address "192.168.1.1".', $component->render()->crawler()->text());
    }

    public function testItShowsTheMatchesAndTheDatesOfEachUser(): void
    {
        $client = self::createClient();
        self::mockTime('2024-03-15 10:00:00');
        UserFactory::createOne([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'registrationIp' => '192.168.1.5',
            'mostRecentLoginIp' => '192.168.1.5',
            'lastLoginAt' => new \DateTimeImmutable('2024-03-15 08:00:00'),
        ]);
        self::getContainer()->get(Connection::class)->update('users', ['created_at' => '2024-03-10 10:00:00'], ['email' => 'test@example.com']);
        $component = $this->checker($client);

        $html = $component->set('ipAddress', '192.168.1.5')->call('check')->render()->crawler();

        $row = $html->filter('tbody tr');
        self::assertCount(1, $row);
        self::assertStringContainsString('Test User', $row->text());
        self::assertStringContainsString('test@example.com', $row->text());
        self::assertSame(2, substr_count($row->text(), 'Match'));
        self::assertStringNotContainsString('No Match', $row->text());
        self::assertStringContainsString('5 days ago', $row->text());
        self::assertStringContainsString('2 hours ago', $row->text());
    }

    public function testAnAddressWithoutUsersShowsNoMatches(): void
    {
        $client = self::createClient();
        $component = $this->checker($client);

        $component->set('ipAddress', '10.9.9.9')->call('check');

        self::assertStringContainsString('Unable to find information for "10.9.9.9" in the database.', $component->render()->crawler()->text());
    }

    public function testClearResetsTheSearch(): void
    {
        $client = self::createClient();
        self::user('192.168.1.5', '192.168.1.5');
        $component = $this->checker($client);
        $component->set('ipAddress', '192.168.1.5')->call('updateSearchType', ['type' => 'login'])->call('check');
        self::assertCount(1, self::ipChecker($component)->getResults());

        $component->call('clear');

        $checker = self::ipChecker($component);
        self::assertNull($checker->ipAddress);
        self::assertFalse($checker->isChecked());
        self::assertSame([], $checker->getResults());
        self::assertSame('both', $checker->searchType);
    }

    public function testItUpdatesTheSearchType(): void
    {
        $client = self::createClient();
        $component = $this->checker($client);
        self::assertSame('both', self::ipChecker($component)->searchType);

        foreach (['registration', 'login', 'both'] as $type) {
            $component->call('updateSearchType', ['type' => $type]);
            self::assertSame($type, self::ipChecker($component)->searchType);
        }
    }

    public function testAnAddressInTheUrlStartsTheSearch(): void
    {
        $client = self::createClient();
        self::user('192.168.1.5', '10.0.0.1');
        $client->loginUser(self::admin());

        $crawler = $client->request('GET', '/admin/ip-checker/192.168.1.5');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('body', 'IP Match Found');
    }

    private static function ipChecker(TestLiveComponent $component): IpChecker
    {
        $checker = $component->component();
        self::assertInstanceOf(IpChecker::class, $checker);

        return $checker;
    }

    private function checker(KernelBrowser $client): TestLiveComponent
    {
        return $this->createLiveComponent('Admin:IpChecker', client: $client)->actingAs(self::admin());
    }

    private static function admin(): User
    {
        return UserFactory::findOrCreate(['email' => 'admin@example.com']);
    }

    private static function user(string $registrationIp, string $loginIp): void
    {
        UserFactory::createOne(['registrationIp' => $registrationIp, 'mostRecentLoginIp' => $loginIp]);
    }
}
