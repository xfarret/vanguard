<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Mercure;

use App\Manager\RemoteServerManager;
use App\Manager\BackupTaskManager;
use App\Manager\BackupDestinationManager;
use App\Service\Mercure\SubscriberToken;
use App\Tests\Factory\BackupDestinationFactory;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mercure\HubInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Autorisations des canaux privés de routes/channels.php : le propriétaire seulement.
 */
final class SubscriberTokenTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testTheTokenOnlyGrantsTheTopicsOfTheUser(): void
    {
        $user = UserFactory::createOne();
        $server = RemoteServerFactory::createOne(['user' => $user]);
        $destination = BackupDestinationFactory::createOne(['user' => $user]);
        $task = BackupTaskFactory::createOne(['user' => $user, 'remoteServer' => $server, 'backupDestination' => $destination]);
        $otherTask = BackupTaskFactory::createOne();

        $service = $this->service();

        $expected = [
            '/backup-tasks/'.$task->getId(),
            '/backup-tasks/'.$task->getId().'/log',
            '/backup-tasks/'.$task->getId().'/logs',
            '/remote-servers/'.$server->getId(),
            '/backup-destinations/'.$destination->getId(),
        ];
        self::assertSame($expected, $service->topics($user));
        self::assertSame(['subscribe'], $service->grant($user)->actions);

        $payload = json_decode(base64_decode(strtr(explode('.', $service->create($user))[1], '-_', '+/'), true) ?: '', true, flags: \JSON_THROW_ON_ERROR);
        $claims = json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        foreach ($expected as $topic) {
            self::assertStringContainsString('"'.$topic.'"', $claims);
        }
        self::assertStringNotContainsString('"/backup-tasks/'.$otherTask->getId().'"', $claims);
    }

    public function testAUserWithoutResourcesGetsNoTopic(): void
    {
        self::assertSame([], $this->service()->topics(UserFactory::createOne()));
    }

    /**
     * Construit à la main : aucune page ne s'en sert encore (étape 7), le conteneur l'a retiré.
     */
    private function service(): SubscriberToken
    {
        $container = self::getContainer();

        return new SubscriberToken($container->get(HubInterface::class), $container->get(BackupTaskManager::class), $container->get(RemoteServerManager::class), $container->get(BackupDestinationManager::class));
    }
}
