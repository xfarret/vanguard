<?php

declare(strict_types=1);

namespace App\Api\State;

use App\Service\Backup\BackupScheduleService;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\Resource\ResourceList;
use App\Api\Resource\ScheduledBackupTaskResource;
use App\Helper\UserDateHelper;
use App\Service\BackupTaskService;
use Symfony\Component\Clock\ClockInterface;

/**
 * LoadScheduledBackupTasksAction, avec l'heure du planning de Symfony (BackupScheduleService).
 *
 * @implements ProviderInterface<ResourceList<ScheduledBackupTaskResource>>
 */
final readonly class ScheduledBackupTaskProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private BackupTaskService $backupTaskService,
        private ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ResourceList
    {
        $user = $this->lookup->user();

        return new ResourceList(array_map(static fn (array $upcoming): ScheduledBackupTaskResource => new ScheduledBackupTaskResource(
            (int) $upcoming['task']->getId(),
            $upcoming['task']->getLabel(),
            ucfirst($upcoming['task']->getType()),
            $upcoming['nextRun']->format(\DateTimeInterface::ATOM),
            mb_ucfirst(UserDateHelper::format($upcoming['nextRun'], $user, 'EEEE, d MMMM y HH:mm')),
        ), $this->backupTaskService->upcomingForUser($user, $this->clock->now())));
    }
}
