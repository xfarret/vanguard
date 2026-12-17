<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Form\ChangePasswordType;
use App\Service\UserService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Changement du mot de passe (profile.update-password-form de Laravel). Les champs de mot
 * de passe ne sont jamais renvoyés, ils se vident après chaque envoi comme dans Laravel.
 */
#[AsLiveComponent]
final class PasswordForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;
    use Toasts;

    #[LiveAction]
    public function save(UserService $userService, TranslatorInterface $translator): void
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page du profil demande un utilisateur connecté.');
        }

        $this->submitForm();
        $userService->changePassword($user, $this->getForm()->get('plainPassword')->getData());
        $this->resetForm();
        $this->toast('success', $translator->trans('Password updated.'));
    }

    /**
     * @return FormInterface<array{currentPassword: string, plainPassword: string}|null>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(ChangePasswordType::class);
    }
}
