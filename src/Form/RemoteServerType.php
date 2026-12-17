<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<RemoteServerData>
 */
final class RemoteServerType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, ['label' => 'Label', 'empty_data' => '', 'attr' => ['autofocus' => true]])
            ->add('ipAddress', TextType::class, ['label' => 'Host', 'empty_data' => '']);
        if ($options['tunnel_choice']) {
            $builder->add('useTunnelSsh', CheckboxType::class, ['label' => 'Use an SSH tunnel', 'required' => false]);
        }
        $builder
            ->add('port', IntegerType::class, ['label' => 'SSH Port', 'required' => false, 'invalid_message' => 'Please enter a valid port number.'])
            ->add('username', TextType::class, ['label' => 'SSH Username', 'required' => false, 'attr' => ['placeholder' => 'user']])
            ->add('databaseUsername', TextType::class, [
                'label' => 'Database Username',
                'required' => false,
                'attr' => ['autocomplete' => 'off'],
                'help' => 'Optional. The database user used for database backups. Leave empty to use the SSH user.',
            ])
            ->add('databasePassword', PasswordType::class, [
                'label' => 'Database Password',
                'required' => false,
                'always_empty' => false,
                'help' => $options['tunnel_choice']
                    ? 'The password is essential for performing database backup tasks. We encrypt the password upon receiving it.'
                    : 'If you want to keep your current database password, leave the password field empty. If you want to change it, type the new password into the field.',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RemoteServerData::class, 'tunnel_choice' => true]);
        $resolver->setAllowedTypes('tunnel_choice', 'bool');
    }
}
