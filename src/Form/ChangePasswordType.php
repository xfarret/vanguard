<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Changement du mot de passe (profile.update-password-form de Laravel).
 *
 * @extends AbstractType<array{currentPassword: string, plainPassword: string}>
 */
final class ChangePasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('currentPassword', PasswordType::class, [
                'label' => 'Current Password',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [
                    new Assert\NotBlank(message: 'Please enter your password.'),
                    new UserPassword(message: 'The password you have entered is incorrect. Please try again.'),
                ],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'first_options' => ['label' => 'New Password', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => ['label' => 'Confirm Password', 'attr' => ['autocomplete' => 'new-password']],
                'invalid_message' => 'Please confirm your password.',
                'constraints' => [new Assert\NotBlank(message: 'Please enter your password.'), new Assert\Length(min: 8, max: 4096)],
            ]);
    }
}
