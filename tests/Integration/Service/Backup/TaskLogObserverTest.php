<?php

declare(strict_types=1);

namespace App\Tests\Integration\Service\Backup;

use App\BackupEngine\Model\ScriptSettings;
use App\Entity\BackupTask;
use App\Entity\Script;
use App\Manager\BackupTaskManager;
use App\Service\Backup\TaskLogObserver;
use App\Service\Mercure\LiveUpdateService;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\BackupTaskLogFactory;
use App\Tests\Factory\ScriptFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Résultat d'un script enregistré après son exécution (markAsSuccessful(),
 * markAsUnsuccessful() et wasSucessful() de Unit/Models/ScriptTest).
 */
final class TaskLogObserverTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testAScriptIsMarkedAsSuccessfulOrUnsuccessful(): void
    {
        $script = ScriptFactory::createOne(['type' => Script::TYPE_PRESCRIPT]);
        $task = BackupTaskFactory::createOne();
        $task->addScript($script);
        $clock = new MockClock('2026-12-18 10:00:00');
        $observer = $this->observer($task, $clock);
        $settings = new ScriptSettings($script->getId()->toRfc4122(), $script->getLabel(), $script->getScript());

        $observer->onScriptFinished($settings, 'done', true);
        self::assertEquals($clock->now(), $script->getSuccessfulAt());
        self::assertSame('done', $script->getOutput());

        $observer->onScriptFinished($settings, 'failed', false);
        self::assertNull($script->getSuccessfulAt());
        self::assertSame('failed', $script->getOutput());
    }

    private function observer(BackupTask $task, MockClock $clock): TaskLogObserver
    {
        $container = self::getContainer();

        return new TaskLogObserver(
            $task,
            BackupTaskLogFactory::createOne(['backupTask' => $task]),
            $container->get(BackupTaskManager::class),
            $clock,
            $container->get(LiveUpdateService::class),
        );
    }
}
