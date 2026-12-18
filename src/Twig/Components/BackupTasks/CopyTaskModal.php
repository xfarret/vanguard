<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Manager\BackupTaskManager;
use App\Service\BackupTaskService;
use App\Twig\Components\Toasts;
use App\Validator\UniqueRunTimePerServer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\ValidatableComponentTrait;

/**
 * Copie d'une tâche avec une nouvelle heure (Livewire CopyTaskModal). L'heure est saisie
 * dans le fuseau de l'utilisateur, comme dans les formulaires : Laravel enregistrait la
 * valeur saisie telle quelle, en UTC. Seules les tâches de l'utilisateur peuvent être
 * copiées : Laravel acceptait n'importe quel identifiant.
 */
#[AsLiveComponent]
final class CopyTaskModal
{
    use DefaultActionTrait;
    use Toasts;
    use ValidatableComponentTrait;

    #[LiveProp(writable: true, onUpdated: 'taskSelected')]
    #[Assert\NotNull(message: 'Please choose the backup task you wish to copy.')]
    public ?int $taskId = null;

    #[LiveProp(writable: true)]
    #[Assert\Length(max: 255)]
    public ?string $newLabel = null;

    #[LiveProp(writable: true)]
    #[Assert\Choice(choices: [BackupTask::FREQUENCY_DAILY, BackupTask::FREQUENCY_WEEKLY])]
    public string $frequency = BackupTask::FREQUENCY_DAILY;

    #[LiveProp(writable: true)]
    #[Assert\Regex(pattern: '/^([01]?\d|2[0-3]):([0-5]\d)$/', message: 'You have entered an invalid time. Please enter a time in the format HH:MM.')]
    public string $timeToRun = '00:00';

    public function __construct(
        private readonly Security $security,
        private readonly BackupTaskManager $backupTaskManager,
        private readonly BackupTaskService $backupTaskService,
    ) {
    }

    /**
     * @return list<BackupTask>
     */
    public function getTasks(): array
    {
        return $this->backupTaskManager->findForUser($this->user());
    }

    /**
     * @return list<string>
     */
    public function getTimes(): array
    {
        return array_map(static fn (int $quarter): string => \sprintf('%02d:%02d', intdiv($quarter, 4), ($quarter % 4) * 15), range(0, 95));
    }

    public function taskSelected(): void
    {
        $task = $this->selectedTask();
        if (!$task instanceof \App\Entity\BackupTask) {
            return;
        }
        ['frequency' => $this->frequency, 'time' => $this->timeToRun] = $this->backupTaskService->localSchedule($task, $this->user());
    }

    #[LiveAction]
    public function copy(TranslatorInterface $translator): void
    {
        $this->validate();
        $original = $this->selectedTask();
        if (!$original instanceof \App\Entity\BackupTask) {
            throw new \LogicException('La validation garantit une tâche de l\'utilisateur.');
        }

        $this->backupTaskService->saveCopy($this->buildCopy($original), $original);

        $this->taskId = null;
        $this->newLabel = null;
        $this->frequency = BackupTask::FREQUENCY_DAILY;
        $this->timeToRun = '00:00';
        $this->clearValidation();
        $this->emit('backupTaskStatusChanged');
        $this->dispatchBrowserEvent('close-modal', ['name' => 'copy-backup-task']);
        $this->toast('success', $translator->trans('The backup task has been copied.'));
    }

    #[Assert\Callback]
    public function validateTask(ExecutionContextInterface $context): void
    {
        if (null === $this->taskId) {
            return;
        }
        $original = $this->selectedTask();
        if (!$original instanceof \App\Entity\BackupTask) {
            $context->buildViolation('The selected backup task is invalid.')->atPath('taskId')->addViolation();

            return;
        }
        if (1 !== preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $this->timeToRun)) {
            return;
        }

        $violations = $context->getValidator()->validate($this->buildCopy($original), new UniqueRunTimePerServer());
        foreach ($violations as $violation) {
            $context->buildViolation((string) $violation->getMessage())->atPath('timeToRun')->addViolation();
        }
    }

    private function buildCopy(BackupTask $original): BackupTask
    {
        return $this->backupTaskService->buildCopy($original, $this->user(), $this->newLabel, $this->frequency, $this->timeToRun);
    }

    private function selectedTask(): ?BackupTask
    {
        return null === $this->taskId ? null : $this->backupTaskManager->findOneForUser($this->taskId, $this->user());
    }

    private function user(): User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La copie demande un utilisateur connecté.');
        }

        return $user;
    }
}
