<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BackupTask;
use App\Entity\Script;
use App\Entity\User;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulaire des scripts (Livewire Scripts\Forms\AbstractScriptForm). Le champ backupTasks
 * n'est pas lié au script : le composant rattache le script aux tâches choisies.
 *
 * @extends AbstractType<Script>
 */
final class ScriptType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $options['user'];

        $builder
            ->add('label', TextType::class, [
                'label' => 'Label',
                'empty_data' => '',
                'attr' => ['autofocus' => true],
                'constraints' => [new Assert\NotBlank(message: 'Please enter a label.')],
            ])
            ->add('type', ChoiceType::class, [
                'label' => 'Script Type',
                'choices' => ['Pre-backup Script' => Script::TYPE_PRESCRIPT, 'Post-backup Script' => Script::TYPE_POSTSCRIPT],
                'empty_data' => '',
                'help' => 'Please choose whether the script should run before or after the backup task.',
                'constraints' => [new Assert\NotBlank(message: 'Please select a script type.')],
            ])
            ->add('script', TextareaType::class, [
                'label' => 'Script Content',
                'empty_data' => '',
                'attr' => ['rows' => 10, 'class' => 'font-mono', 'placeholder' => "#!/bin/bash\n# Your script code here\n# Example:\necho 'Backup starting...'"],
                'constraints' => [new Assert\NotBlank(message: 'Please enter a script.')],
            ])
            ->add('backupTasks', EntityType::class, [
                'label' => 'Assign to Backup Tasks',
                'class' => BackupTask::class,
                'query_builder' => static fn (EntityRepository $tasks): QueryBuilder => $tasks->createQueryBuilder('t')
                    ->andWhere('t.user = :user')
                    ->setParameter('user', $user)
                    ->orderBy('t.label'),
                'choice_label' => 'label',
                'multiple' => true,
                'expanded' => true,
                'mapped' => false,
                'required' => false,
                'data' => $options['backup_tasks'],
                'help' => 'A backup task can only have one pre-backup or post-backup script assigned at a time. Selecting a task with an existing script will replace that script.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Script::class, 'backup_tasks' => []]);
        $resolver->setRequired('user');
        $resolver->setAllowedTypes('user', User::class);
        $resolver->setAllowedTypes('backup_tasks', 'array');
    }
}
