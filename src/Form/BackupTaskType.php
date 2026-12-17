<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\NotificationStream;
use App\Entity\RemoteServer;
use App\Entity\Tag;
use App\Entity\User;
use App\Twig\NotificationStreamExtension;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * @extends AbstractType<BackupTaskData>
 */
final class BackupTaskType extends AbstractType
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly NotificationStreamExtension $streams,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $options['user'];
        $owned = static fn (EntityRepository $repository): QueryBuilder => $repository->createQueryBuilder('e')
            ->andWhere('e.user = :user')
            ->setParameter('user', $user)
            ->orderBy('e.label');

        $builder
            ->add('label', TextType::class, ['label' => 'Label', 'empty_data' => '', 'attr' => ['autofocus' => true]])
            ->add('description', TextareaType::class, ['label' => 'Description', 'required' => false])
            ->add('tags', EntityType::class, [
                'label' => 'Tags',
                'class' => Tag::class,
                'query_builder' => $owned,
                'choice_label' => 'label',
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'invalid_message' => 'One or more of the selected tags do not exist.',
                'help' => 'Tags are a way to categorize your backup tasks. You can use them to filter and search for tasks later.',
            ])
            ->add('backupType', ChoiceType::class, [
                'label' => 'Backup Type',
                'choices' => ['Files' => BackupTask::TYPE_FILES, 'Database' => BackupTask::TYPE_DATABASE],
                'invalid_message' => 'The backup type must be either "files" or "database".',
            ])
            ->add('backupDestination', EntityType::class, [
                'label' => 'Backup Destination',
                'class' => BackupDestination::class,
                'query_builder' => $owned,
                'choice_label' => static fn (BackupDestination $destination): string => $destination->getLabel().' - '.ucfirst((string) $destination->getTypeLabel()),
                'choice_translation_domain' => false,
                'placeholder' => '',
                'required' => false,
                'invalid_message' => 'The selected backup destination is invalid.',
                'help' => 'Choose the backup destination where you want to store the backup files. If you have not yet set up a backup destination, you can do so in the Backup Destinations section.',
            ])
            ->add('backupsToKeep', IntegerType::class, [
                'label' => 'Maximum Backups to Keep',
                'attr' => ['min' => 0, 'max' => 50],
                'invalid_message' => 'The number of backups to keep must be an integer.',
                'help' => 'Set the maximum limit for stored backups. Any backups exceeding this limit will be removed, starting with the oldest. Enter 0 to disable and store all backups.',
            ])
            ->add('sourcePath', TextType::class, [
                'label' => 'Path of Directory on Remote Server to Backup',
                'required' => false,
                'attr' => ['placeholder' => '/path/to/backup'],
                'help' => 'Please provide the UNIX path of the directory on your remote server that you would like to backup.',
            ])
            ->add('databaseName', TextType::class, [
                'label' => 'Database Name',
                'required' => false,
                'help' => 'The name of the database you want to back up.',
            ])
            ->add('databaseType', ChoiceType::class, [
                'label' => 'Database Type',
                'choices' => BackupTaskData::DATABASE_TYPES,
                'required' => false,
                'placeholder' => false,
                'invalid_message' => 'Please choose a supported database type.',
                'help' => 'Vanguard detects the database type from the clients installed on the remote server, and picks MySQL when both are installed. Choose the type to skip the detection.',
            ])
            ->add('databaseHost', TextType::class, ['label' => 'Database Host', 'required' => false, 'attr' => ['placeholder' => 'localhost']])
            ->add('databasePort', IntegerType::class, [
                'label' => 'Database Port',
                'required' => false,
                'invalid_message' => 'The port must be a number.',
            ])
            ->add('excludedDatabaseTables', TextType::class, [
                'label' => 'Excluded Database Tables',
                'required' => false,
                'attr' => ['placeholder' => 'table1,table2,table3'],
                'help' => 'If you want to exclude certain tables from the backup, you can list them here, separated by commas. This can be useful if you have large tables that you don\'t need to back up.',
            ])
            ->add('encryptionPassword', PasswordType::class, [
                'label' => 'Encryption Password',
                'required' => false,
                'help' => $options['editing']
                    ? 'You can optionally set an encryption password which will enhance the security of this backup. If you have an encrypted password already, you can change it by updating this field.'
                    : 'You can optionally set an encryption password which will enhance the security of this backup.',
            ])
            ->add('appendedFileName', TextType::class, [
                'label' => 'Additional Filename Text',
                'required' => false,
                'help' => 'You have the option to add extra characters to the filename. This can make it easier for you to identify the file later.',
            ])
            ->add('storePath', TextType::class, [
                'label' => 'Backup Destination Directory',
                'required' => false,
                'attr' => ['placeholder' => '/save/to/path'],
                'help' => 'This is the directory path where the backup will be stored. If the specified folders do not exist, they will be automatically created. If not specified, the backup files will be placed in the root directory of your backup destination.',
            ])
            ->add('useCustomCron', CheckboxType::class, [
                'label' => 'Use Custom Cron',
                'required' => false,
                'block_prefix' => 'toggle',
                'help' => 'You can choose to define a cron expression for more detailed scheduling control.',
            ])
            ->add('frequency', ChoiceType::class, [
                'label' => 'Backup Frequency',
                'choices' => ['Daily' => BackupTask::FREQUENCY_DAILY, 'Weekly' => BackupTask::FREQUENCY_WEEKLY],
                'required' => false,
                'placeholder' => false,
            ])
            ->add('weeklyDay', ChoiceType::class, [
                'label' => 'Day of the Week',
                'choices' => ['Monday' => 1, 'Tuesday' => 2, 'Wednesday' => 3, 'Thursday' => 4, 'Friday' => 5, 'Saturday' => 6, 'Sunday' => 0],
                'required' => false,
                'placeholder' => false,
            ])
            ->add('cronExpression', TextType::class, ['label' => 'Cron Expression', 'required' => false, 'attr' => ['placeholder' => '* * * * *']])
            ->add('notificationStreams', EntityType::class, [
                'label' => 'Notifications',
                'class' => NotificationStream::class,
                'query_builder' => $owned,
                'choice_label' => fn (NotificationStream $stream): string => $stream->getLabel().'('.$this->translator->trans((string) $this->streams->label($stream->getType())).')',
                'choice_translation_domain' => false,
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'help' => 'Notifications about this backup task will be sent on the notification streams you choose.',
            ]);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($user): void {
            $data = $event->getData();
            $this->addScheduleFields($event->getForm(), $user, $data instanceof BackupTaskData ? $data : null);
        });
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($user): void {
            $submitted = $event->getData();
            $type = \is_array($submitted) && \is_string($submitted['backupType'] ?? null) ? $submitted['backupType'] : BackupTask::TYPE_FILES;
            $time = \is_array($submitted) && \is_string($submitted['timeToRun'] ?? null) ? $submitted['timeToRun'] : null;
            $this->addRemoteServerField($event->getForm(), $user, $type);
            $this->addTimeField($event->getForm(), $time);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => BackupTaskData::class, 'editing' => false]);
        $resolver->setRequired('user');
        $resolver->setAllowedTypes('user', User::class);
        $resolver->setAllowedTypes('editing', 'bool');
    }

    /**
     * @param FormInterface<mixed> $form
     */
    private function addScheduleFields(FormInterface $form, User $user, ?BackupTaskData $data): void
    {
        $this->addRemoteServerField($form, $user, $data->backupType ?? BackupTask::TYPE_FILES);
        $this->addTimeField($form, $data?->timeToRun);
    }

    /**
     * Une sauvegarde de base de données demande un serveur avec un mot de passe de base
     * (updatedBackupType()).
     *
     * @param FormInterface<mixed> $form
     */
    private function addRemoteServerField(FormInterface $form, User $user, string $type): void
    {
        $form->add('remoteServer', EntityType::class, [
            'label' => 'Remote Server',
            'class' => RemoteServer::class,
            'query_builder' => static function (EntityRepository $servers) use ($user, $type): QueryBuilder {
                $query = $servers->createQueryBuilder('s')
                    ->andWhere('s.user = :user')
                    ->andWhere('s.markedForDeletionAt IS NULL')
                    ->setParameter('user', $user)
                    ->orderBy('s.label');

                return BackupTask::TYPE_DATABASE === $type ? $query->andWhere('s.databasePassword IS NOT NULL') : $query;
            },
            'choice_label' => static fn (RemoteServer $server): string => $server->getLabel().' ('.$server->getIpAddress().')',
            'choice_translation_domain' => false,
            'placeholder' => '',
            'required' => false,
            'invalid_message' => 'The selected remote server is invalid.',
            'help' => 'Choose the remote server from which you want to create a backup. Remember, if you plan to perform database backups on any remote server, you must set a database password for it.',
        ]);
    }

    /**
     * Les quarts d'heure de BackupTimes::quarterHours(), plus l'heure actuelle d'une tâche
     * créée par l'API à une autre minute.
     *
     * @param FormInterface<mixed> $form
     */
    private function addTimeField(FormInterface $form, ?string $current): void
    {
        $times = [];
        for ($quarter = 0; $quarter < 96; ++$quarter) {
            $time = \sprintf('%02d:%02d', intdiv($quarter, 4), ($quarter % 4) * 15);
            $times[$time] = $time;
        }
        if (null !== $current && 1 === preg_match('/^\d{2}:\d{2}$/', $current)) {
            $times[$current] = $current;
            ksort($times);
        }

        $form->add('timeToRun', ChoiceType::class, [
            'label' => 'Time to Backup',
            'choices' => $times,
            'choice_translation_domain' => false,
            'required' => false,
            'placeholder' => false,
            'invalid_message' => 'You have entered an invalid time. Please enter a time in the format HH:MM.',
        ]);
    }
}
