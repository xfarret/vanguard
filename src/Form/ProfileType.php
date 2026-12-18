<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BackupDestination;
use App\Entity\User;
use App\Helper\TimezoneHelper;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ProfileData>
 */
final class ProfileType extends AbstractType
{
    /**
     * @param array<string, string> $availableLanguages
     */
    public function __construct(
        #[Autowire(param: 'app.available_languages')]
        private readonly array $availableLanguages,
        private readonly ClockInterface $clock,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $user = $options['user'];
        $now = $this->clock->now();

        $builder
            ->add('name', TextType::class, ['label' => 'Name', 'empty_data' => '', 'attr' => ['autocomplete' => 'name']])
            ->add('email', EmailType::class, ['label' => 'Email', 'empty_data' => '', 'attr' => ['autocomplete' => 'username']])
            ->add('gravatarEmail', EmailType::class, [
                'label' => 'Gravatar Email',
                'required' => false,
                'help' => 'Enter an alternative email address to use for your Gravatar picture. If left blank, your primary email will be used.',
            ])
            ->add('timezone', ChoiceType::class, [
                'label' => 'Timezone',
                'choices' => array_flip(TimezoneHelper::choices($now)),
                'choice_translation_domain' => false,
                'invalid_message' => 'The selected timezone is invalid.',
                'help' => 'Your timezone is used to display dates and times to you in your local time.',
            ])
            ->add('language', ChoiceType::class, [
                'label' => 'Language',
                'choices' => array_flip($this->availableLanguages),
                'choice_translation_domain' => false,
                'invalid_message' => 'The selected language is invalid.',
                'help' => 'Select your preferred language. Emails are always sent to you in this language.',
            ])
            ->add('languageForInterface', CheckboxType::class, [
                'label' => 'Use this language for the application interface',
                'help' => 'When unchecked, the application interface stays in English.',
                'required' => false,
            ])
            ->add('preferredBackupDestination', EntityType::class, [
                'label' => 'Default Backup Destination',
                'class' => BackupDestination::class,
                'query_builder' => static fn (EntityRepository $repository): QueryBuilder => $repository->createQueryBuilder('e')
                    ->andWhere('e.user = :user')
                    ->setParameter('user', $user)
                    ->orderBy('e.id'),
                'choice_label' => static fn (BackupDestination $destination): string => $destination->getLabel().' - '.$destination->getTypeLabel(),
                'choice_translation_domain' => false,
                'placeholder' => 'None',
                'required' => false,
                'invalid_message' => 'The selected preferred backup destination id is invalid.',
                'help' => 'The default location for storing new backup tasks.',
            ])
            ->add('paginationCount', ChoiceType::class, [
                'label' => 'Items per Page',
                'choices' => array_combine(array_map(static fn (int $count): string => $count.' per page', ProfileData::PAGINATION_COUNTS), ProfileData::PAGINATION_COUNTS),
                'choice_translation_domain' => false,
                'invalid_message' => 'The pagination count must be 15, 30, 50, or 100.',
                'help' => 'Control how many items are displayed in lists throughout the application.',
            ])
            ->add('receivingWeeklySummaryEmail', CheckboxType::class, [
                'label' => 'Weekly Backup Summary Emails',
                'required' => false,
                'block_prefix' => 'toggle',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ProfileData::class]);
        $resolver->setRequired('user');
        $resolver->setAllowedTypes('user', User::class);
    }
}
