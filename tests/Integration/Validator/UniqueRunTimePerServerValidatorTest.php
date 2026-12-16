<?php

declare(strict_types=1);

namespace App\Tests\Integration\Validator;

use App\Entity\BackupTask;
use App\Tests\Factory\BackupTaskFactory;
use App\Tests\Factory\RemoteServerFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * UniqueScheduledTimePerRemoteServer dans Laravel, étendue au cron personnalisé.
 */
final class UniqueRunTimePerServerValidatorTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private const string MESSAGE = 'The scheduled time for this remote server is already taken. Please choose a different time.';

    public function testItRejectsTheSameTimeOnTheSameServer(): void
    {
        $existing = BackupTaskFactory::createOne(['timeToRunAt' => '02:30']);
        $task = $this->newTask($existing, '02:30');

        self::assertSame(['timeToRunAt' => self::MESSAGE], $this->violations($task));
    }

    public function testItAcceptsAnotherTimeOrAnotherServer(): void
    {
        $existing = BackupTaskFactory::createOne(['timeToRunAt' => '02:30']);

        self::assertSame([], $this->violations($this->newTask($existing, '02:31')));
        self::assertSame([], $this->violations($this->newTask($existing, '02:30')->setRemoteServer(RemoteServerFactory::createOne())));
    }

    public function testItIgnoresTheTaskBeingEdited(): void
    {
        $task = BackupTaskFactory::createOne(['timeToRunAt' => '02:30']);

        self::assertSame([], $this->violations($task));
    }

    public function testItComparesCustomCronExpressions(): void
    {
        $existing = BackupTaskFactory::createOne(['frequency' => BackupTask::FREQUENCY_WEEKLY, 'timeToRunAt' => '02:30', 'weeklyDay' => 1]);

        $everyQuarter = $this->newTask($existing, null)->setFrequency(null)->setCustomCronExpression('*/15 * * * *');
        self::assertSame(['customCronExpression' => self::MESSAGE], $this->violations($everyQuarter));

        $otherDays = $this->newTask($existing, null)->setFrequency(null)->setCustomCronExpression('30 2 * * 2-5');
        self::assertSame([], $this->violations($otherDays));
    }

    private function newTask(BackupTask $sameServerAs, ?string $time): BackupTask
    {
        return new BackupTask()
            ->setUser($sameServerAs->getUser())
            ->setRemoteServer($sameServerAs->getRemoteServer())
            ->setFrequency(BackupTask::FREQUENCY_DAILY)
            ->setTimeToRunAt($time);
    }

    /**
     * @return array<string, string>
     */
    private function violations(BackupTask $task): array
    {
        $violations = [];
        foreach (self::getContainer()->get(ValidatorInterface::class)->validate($task) as $violation) {
            if (self::MESSAGE === $violation->getMessage()) {
                $violations[$violation->getPropertyPath()] = $violation->getMessage();
            }
        }

        return $violations;
    }
}
