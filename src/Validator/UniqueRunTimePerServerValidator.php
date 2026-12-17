<?php

declare(strict_types=1);

namespace App\Validator;

use App\Manager\BackupTaskManager;
use App\Service\Backup\BackupScheduleService;
use App\Entity\BackupTask;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

final class UniqueRunTimePerServerValidator extends ConstraintValidator
{
    public function __construct(
        private readonly BackupTaskManager $backupTaskManager,
        private readonly BackupScheduleService $backupScheduleService,
        private readonly ClockInterface $clock,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueRunTimePerServer) {
            throw new UnexpectedTypeException($constraint, UniqueRunTimePerServer::class);
        }
        if (!$value instanceof BackupTask) {
            throw new UnexpectedValueException($value, BackupTask::class);
        }
        $expression = BackupScheduleService::cronExpression($value);
        $server = $value->getRemoteServer();
        if (null === $expression || !$server instanceof \App\Entity\RemoteServer) {
            return;
        }

        foreach ($this->backupTaskManager->findForServer($server) as $other) {
            if ($other === $value || (null !== $value->getId() && $other->getId() === $value->getId())) {
                continue;
            }
            $otherExpression = BackupScheduleService::cronExpression($other);
            if (null !== $otherExpression && $this->backupScheduleService->conflicts($expression, $otherExpression, $this->clock->now())) {
                $this->context->buildViolation($constraint->message)
                    ->atPath(null !== $value->getCustomCronExpression() ? 'customCronExpression' : 'timeToRunAt')
                    ->addViolation();

                return;
            }
        }
    }
}
