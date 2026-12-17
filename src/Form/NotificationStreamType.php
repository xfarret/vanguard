<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\NotificationStream;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Formulaire des flux de notification. Le libellé et le type HTML du champ « value », et
 * la clé d'utilisateur Pushover, suivent le type choisi.
 *
 * @extends AbstractType<NotificationStreamData>
 */
final class NotificationStreamType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $types = [
            'Discord Webhook' => NotificationStream::TYPE_DISCORD,
            'Slack Webhook' => NotificationStream::TYPE_SLACK,
            'Microsoft Teams Webhook' => NotificationStream::TYPE_TEAMS,
            'Email' => NotificationStream::TYPE_EMAIL,
            'Pushover' => NotificationStream::TYPE_PUSHOVER,
        ];
        if ($options['telegram']) {
            $types['Telegram'] = NotificationStream::TYPE_TELEGRAM;
        }

        $builder
            ->add('label', TextType::class, ['label' => 'Label', 'empty_data' => '', 'attr' => ['autofocus' => true]])
            ->add('type', ChoiceType::class, [
                'label' => 'Type',
                'choices' => $types,
                'empty_data' => '',
                'invalid_message' => 'Please select a valid notification type.',
            ])
            ->add('successNotification', CheckboxType::class, [
                'label' => 'Successful Backups',
                'required' => false,
                'block_prefix' => 'toggle',
                'help' => 'Receive notifications when backups complete successfully.',
            ])
            ->add('failedNotification', CheckboxType::class, [
                'label' => 'Failed Backups',
                'required' => false,
                'block_prefix' => 'toggle',
                'help' => 'Receive notifications when backups fail to complete.',
            ]);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $data = $event->getData();
            self::addTypeFields($event->getForm(), $data instanceof NotificationStreamData ? $data->type : NotificationStream::TYPE_EMAIL);
        });
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();
            $type = \is_array($data) && \is_string($data['type'] ?? null) ? $data['type'] : '';
            self::addTypeFields($event->getForm(), $type);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NotificationStreamData::class, 'telegram' => false]);
        $resolver->setAllowedTypes('telegram', 'bool');
    }

    /**
     * @param FormInterface<NotificationStreamData|null> $form
     */
    private static function addTypeFields(FormInterface $form, string $type): void
    {
        $label = NotificationStreamData::VALUE_FIELDS[$type][0] ?? 'Value';
        $form->add('value', TextType::class, ['label' => $label, 'empty_data' => '']);

        if (NotificationStream::TYPE_PUSHOVER === $type) {
            $form->add('additionalFieldOne', TextType::class, ['label' => 'User Key', 'required' => false]);
        } elseif ($form->has('additionalFieldOne')) {
            $form->remove('additionalFieldOne');
        }
    }
}
