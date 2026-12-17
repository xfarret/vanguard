<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Backup\LocalSchedule;
use App\Entity\BackupTask;
use App\Entity\User;
use App\Repository\BackupTaskRepository;
use App\Repository\TaggableRepository;
use App\Twig\Components\Toasts;
use App\Validator\UniqueRunTimePerServer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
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
        private readonly BackupTaskRepository $tasks,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<BackupTask>
     */
    public function getTasks(): array
    {
        return $this->tasks->findBy(['user' => $this->user()], ['label' => 'ASC']);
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
        $this->frequency = $task->getFrequency() ?? BackupTask::FREQUENCY_DAILY;
        $time = $task->getTimeToRunAt();
        $this->timeToRun = null !== $time && 1 === preg_match('/^\d{1,2}:\d{2}$/', $time)
            ? LocalSchedule::fromUtc($time, null, $this->user()->getTimezone(), $this->clock->now())['time']
            : '00:00';
    }

    #[LiveAction]
    public function copy(EntityManagerInterface $entityManager, TaggableRepository $taggables, TranslatorInterface $translator): void
    {
        $this->validate();
        $original = $this->selectedTask();
        if (!$original instanceof \App\Entity\BackupTask) {
            throw new \LogicException('La validation garantit une tâche de l\'utilisateur.');
        }

        $copy = $this->scheduledCopy($original);
        $entityManager->persist($copy);
        foreach ($original->getNotificationStreams() as $stream) {
            $copy->addNotificationStream($stream);
        }
        $entityManager->flush();
        $taggables->sync($copy, $taggables->tagsOf($original));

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

        $violations = $context->getValidator()->validate($this->scheduledCopy($original), new UniqueRunTimePerServer());
        foreach ($violations as $violation) {
            $context->buildViolation((string) $violation->getMessage())->atPath('timeToRun')->addViolation();
        }
    }

    /**
     * Un jour hebdomadaire est repris de la tâche copiée, sinon celui d'aujourd'hui.
     */
    private function scheduledCopy(BackupTask $original): BackupTask
    {
        $timezone = $this->user()->getTimezone();
        $now = $this->clock->now();
        $weekday = null;
        if (BackupTask::FREQUENCY_WEEKLY === $this->frequency) {
            $originalTime = $original->getTimeToRunAt();
            $weekday = null !== $original->getWeeklyDay() && null !== $originalTime
                ? LocalSchedule::fromUtc($originalTime, $original->getWeeklyDay(), $timezone, $now)['weekday']
                : (int) $now->setTimezone(new \DateTimeZone($timezone))->format('w');
        }
        $utc = LocalSchedule::toUtc($this->timeToRun, $weekday, $timezone, $now);

        return $original->copy()
            ->setLabel(null !== $this->newLabel && '' !== $this->newLabel ? $this->newLabel : $original->getLabel().' (Copy)')
            ->setFrequency($this->frequency)
            ->setTimeToRunAt($utc['time'])
            ->setWeeklyDay($utc['weekday'])
            ->setCustomCronExpression(null);
    }

    private function selectedTask(): ?BackupTask
    {
        return null === $this->taskId ? null : $this->tasks->findOneBy(['id' => $this->taskId, 'user' => $this->user()]);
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
