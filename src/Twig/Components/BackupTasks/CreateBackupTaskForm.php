<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Form\BackupTaskData;
use App\Form\BackupTaskType;
use App\Repository\BackupDestinationRepository;
use App\Repository\RemoteServerRepository;
use App\Repository\TaggableRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Création d'une tâche en six étapes (Livewire CreateBackupTaskForm). « Next » valide
 * l'étape en cours ; un nouveau rendu ne valide que les étapes déjà franchies.
 */
#[AsLiveComponent]
final class CreateBackupTaskForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;
    use SavesBackupTask;

    public const int TOTAL_STEPS = 6;

    public const array CRON_PRESETS = [
        '0 0 * * *' => 'Every day at midnight',
        '0 2 * * *' => 'Every day at 2 AM',
        '0 4 * * *' => 'Every day at 4 AM',
        '0 1 * * *' => 'Every day at 1 AM (off-peak hours)',
        '0 23 * * *' => 'Every day at 11 PM',
        '0 */6 * * *' => 'Every 6 hours',
        '0 */12 * * *' => 'Every 12 hours',
        '0 */4 * * *' => 'Every 4 hours',
        '0 */8 * * *' => 'Every 8 hours',
        '0 0 * * 5' => 'Every Friday at midnight',
        '0 0 * * 1' => 'Every Monday at midnight',
        '0 2 * * 6' => 'Every Saturday at 2 AM',
        '0 3 * * 1,4' => 'Every Monday and Thursday at 3 AM',
        '0 2 * * 2,5' => 'Every Tuesday and Friday at 2 AM',
        '0 0 * * 0' => 'Every week on Sunday at midnight',
        '0 1 * * 1' => 'Every week on Monday at 1 AM',
        '0 0 1 * *' => 'Every month on the 1st at midnight',
        '0 2 1 * *' => 'Every month on the 1st at 2 AM',
        '0 3 15 * *' => 'Every month on the 15th at 3 AM',
        '0 0 1 */3 *' => 'Every 3 months on the 1st at midnight',
        '0 0 1 1 *' => 'Every year on Jan 1st at midnight',
        '0 0 */3 * *' => 'Every 3 days at midnight',
        '0 0 */7 * *' => 'Every 7 days at midnight',
        '0 1 */5 * *' => 'Every 5 days at 1 AM',
        '0 9-17 * * 1-5' => 'Every hour from 9 AM to 5 PM, Monday to Friday',
        '0 8,18 * * 1-5' => 'Twice daily at 8 AM and 6 PM, Monday to Friday',
        '0 18 * * 1-5' => 'Every weekday at 6 PM',
        '0 1 1,L * *' => 'On the first and last day of every month at 1 AM',
        '0 2 * * 6,0' => 'Every Saturday and Sunday at 2 AM',
    ];

    #[LiveProp]
    public int $currentStep = 1;

    #[LiveProp(writable: true)]
    public string $cronPresetSearch = '';

    /**
     * Dernière étape à valider pendant cette requête. Par défaut, celles déjà franchies.
     */
    private ?int $validatedThrough = null;

    public function __construct(
        private readonly RemoteServerRepository $servers,
        private readonly BackupDestinationRepository $destinations,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[LiveAction]
    public function nextStep(): void
    {
        $this->validatedThrough = $this->currentStep;
        $this->submitForm();
        $this->currentStep = min($this->currentStep + 1, self::TOTAL_STEPS);
    }

    #[LiveAction]
    public function previousStep(): void
    {
        $this->currentStep = max($this->currentStep - 1, 1);
    }

    #[LiveAction]
    public function setPreset(#[LiveArg] string $expression): void
    {
        $this->formValues['cronExpression'] = $expression;
        $this->cronPresetSearch = '';
    }

    #[LiveAction]
    public function submit(EntityManagerInterface $entityManager, TaggableRepository $taggables): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->validatedThrough = self::TOTAL_STEPS;
        $this->submitForm();
        $data = $this->getForm()->getData();
        $user = $this->getUser();
        if (!$data instanceof BackupTaskData || !$user instanceof User) {
            throw new \LogicException('Le formulaire rend les données de la tâche et la page demande un utilisateur connecté.');
        }

        $this->save((new BackupTask())->setUser($user)->setStatus(BackupTask::STATUS_READY), $data, $entityManager, $taggables);

        $this->addFlash('success', $this->translator->trans('Backup task has been added.'));

        return $this->redirectToRoute('backup-tasks.index');
    }

    /**
     * Préréglages filtrés par la recherche, rangés par groupe (getFilteredCronPresets()).
     *
     * @return array<string, array<string, string>>
     */
    public function getFilteredCronPresets(): array
    {
        $groups = array_fill_keys(array_map($this->translator->trans(...), ['Daily Backups', 'Weekly Backups', 'Monthly Backups', 'Custom Intervals', 'Business Hours']), []);
        foreach (self::CRON_PRESETS as $expression => $description) {
            $translated = $this->translator->trans($description);
            if ('' !== $this->cronPresetSearch && !str_contains(mb_strtolower($translated), mb_strtolower($this->cronPresetSearch))) {
                continue;
            }
            $groups[$this->presetGroup($translated)][$expression] = $translated;
        }

        return array_filter($groups);
    }

    /**
     * Récapitulatif de la dernière étape (getSummary()).
     *
     * @return array<string, string>
     */
    public function getSummary(): array
    {
        $data = $this->getForm()->getData();
        if (!$data instanceof BackupTaskData) {
            return [];
        }

        $notSet = 'Not Set';
        $server = $data->remoteServer;
        $destination = $data->backupDestination;
        $summary = [
            'Label' => $data->label,
            'Description' => $data->description ?: $notSet,
            'Remote Server' => $server instanceof \App\Entity\RemoteServer ? $server->getLabel().' ('.$server->getIpAddress().')' : $notSet,
            'Backup Type' => ucfirst((string) $data->backupType),
            'Backup Destination' => $destination instanceof \App\Entity\BackupDestination ? $destination->getLabel().' - '.ucfirst((string) $destination->getTypeLabel()) : $notSet,
            'Maximum Backups to Keep' => (string) $data->backupsToKeep,
            'Source Path' => $data->sourcePath ?? $notSet,
            'Database Name' => $data->databaseName ?? $notSet,
            'Database Connection' => BackupTask::TYPE_DATABASE === $data->backupType ? $this->databaseConnectionSummary($data) : $notSet,
            'Excluded Database Tables' => $data->excludedDatabaseTables ?? 'None',
            'Additional Filename Text' => $data->appendedFileName ?? $notSet,
            'Backup Destination Directory' => $data->storePath ?? 'Root directory of backup destination',
            'Schedule' => $this->scheduleSummary($data),
            'Supplied Encryption Password' => null !== $data->encryptionPassword && '' !== $data->encryptionPassword ? 'Yes' : 'No',
            'Tags' => [] === $data->tags ? 'None' : implode(', ', array_map(static fn (\App\Entity\Tag $tag): string => $tag->getLabel(), $data->tags)),
            'Notification Streams' => [] === $data->notificationStreams ? 'None' : implode(', ', array_map(static fn (\App\Entity\NotificationStream $stream): string => $stream->getLabel(), $data->notificationStreams)),
        ];

        $translated = [];
        foreach ($summary as $key => $value) {
            $translated[$this->translator->trans($key)] = $this->translator->trans($value);
        }

        return $translated;
    }

    /**
     * @return FormInterface<BackupTaskData>
     */
    protected function instantiateForm(): FormInterface
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page demande un utilisateur connecté.');
        }

        $data = new BackupTaskData($user->getTimezone());
        $data->remoteServer = $this->servers->findOneBy(['user' => $user, 'markedForDeletionAt' => null], ['id' => 'ASC']);
        $data->backupDestination = $user->getPreferredBackupDestination() ?? $this->destinations->findOneBy(['user' => $user], ['id' => 'ASC']);

        return $this->createForm(BackupTaskType::class, $data, [
            'user' => $user,
            'validation_groups' => fn (): array => \array_slice(BackupTaskData::STEPS, 0, max(0, $this->validatedThrough ?? $this->currentStep - 1)),
        ]);
    }

    private function presetGroup(string $description): string
    {
        $lower = mb_strtolower($description);
        $contains = fn (string $text): bool => str_contains($lower, mb_strtolower($this->translator->trans($text)));

        return $this->translator->trans(match (true) {
            $contains('Every day') => 'Daily Backups',
            $contains('Every week') => 'Weekly Backups',
            $contains('Every month') || $contains('Every 3 months') => 'Monthly Backups',
            $contains('Monday to Friday') || $contains('weekday') => 'Business Hours',
            default => 'Custom Intervals',
        });
    }

    private function scheduleSummary(BackupTaskData $data): string
    {
        if ($data->useCustomCron) {
            return 'Custom: '.$data->cronExpression;
        }

        return ucfirst((string) $data->frequency).' at '.$data->timeToRun;
    }

    private function databaseConnectionSummary(BackupTaskData $data): string
    {
        $type = (string) (array_search($data->databaseType ?? '', BackupTaskData::DATABASE_TYPES, true) ?: $data->databaseType);
        $host = trim((string) $data->databaseHost);
        $port = null === $data->databasePort ? '' : (string) $data->databasePort;
        $target = '' === $host && '' === $port
            ? $this->translator->trans('database server of the remote server')
            : ('' === $host ? 'localhost' : $host).('' === $port ? '' : ':'.$port);

        return $this->translator->trans($type).' — '.$target;
    }
}
