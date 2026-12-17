<?php

declare(strict_types=1);

namespace App\Tests\Controller\Ui;

use App\Service\VanguardService;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Bouton de génération des clés SSH (GenerateSSHKeysButtonTest).
 */
final class GenerateSshKeysButtonTest extends WebTestCase
{
    use BrowserEventsTrait;
    use Factories;
    use InteractsWithLiveComponents;
    use ResetDatabase;

    private string $keyDirectory;

    protected function setUp(): void
    {
        $this->keyDirectory = sys_get_temp_dir().'/vanguard-ssh-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        new Filesystem()->remove($this->keyDirectory);
        parent::tearDown();
    }

    public function testAnAdministratorGeneratesTheKeys(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(VanguardService::class, new VanguardService($this->keyDirectory.'/key', 'passphrase', 'https://vanguard.test', '', false, new MockClock()));

        $component = $this->createLiveComponent('GenerateSshKeysButton', client: $client)->actingAs(UserFactory::createOne(['email' => 'admin@example.com']));
        $component->call('generateKeys');

        self::assertFileExists($this->keyDirectory.'/key');
        self::assertFileExists($this->keyDirectory.'/key.pub');
        self::assertSame(['type' => 'success', 'message' => 'SSH key generation started. Please reload the page.'], self::dispatchedToast($component->render()));
    }

    public function testARegularUserCannotGenerateTheKeys(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::getContainer()->set(VanguardService::class, new VanguardService($this->keyDirectory.'/key', 'passphrase', 'https://vanguard.test', '', false, new MockClock()));

        $component = $this->createLiveComponent('GenerateSshKeysButton', client: $client)->actingAs(UserFactory::createOne());
        $component->call('generateKeys');

        self::assertFileDoesNotExist($this->keyDirectory.'/key');
        self::assertSame(['type' => 'error', 'message' => 'You do not have permission to perform this action.'], self::dispatchedToast($component->render()));
    }
}
