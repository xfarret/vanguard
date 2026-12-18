<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\ValidatableComponentTrait;

/**
 * Suppression du compte en trois écrans : avertissement, ressources restantes, mot de
 * passe (profile.delete-user-form de Laravel).
 */
#[AsLiveComponent]
final class DeleteAccountForm extends AbstractController
{
    use DefaultActionTrait;
    use ValidatableComponentTrait;

    public const string VIEW_NOTICE = 'notice';
    public const string VIEW_ELIGIBILITY = 'eligibility';
    public const string VIEW_FINAL = 'final-confirmation';

    /**
     * Libellé, icône et description de chaque ressource du résumé.
     */
    public const array SUMMARY = [
        'backupTasks' => ['Backup Tasks', 'hugeicons:archive-02', 'Scheduled backup operations you have configured.'],
        'remoteServers' => ['Remote Servers', 'hugeicons:hard-drive', 'Linux servers you have connected to your account.'],
        'backupDestinations' => ['Backup Destinations', 'hugeicons:folder-cloud', 'Storage locations (e.g., S3 buckets) for your backups.'],
    ];

    #[LiveProp]
    public string $currentView = self::VIEW_NOTICE;

    #[LiveProp(writable: true)]
    #[Assert\NotBlank(message: 'The password field is required.')]
    public string $confirmationPassword = '';

    public function __construct(
        private readonly UserService $userService,
    ) {
    }

    public function hasPassword(): bool
    {
        return null !== $this->currentUser()->getPassword();
    }

    public function isEligible(): bool
    {
        return $this->userService->canDeleteAccount($this->currentUser());
    }

    /**
     * @return array{backupTasks: int, remoteServers: int, backupDestinations: int}
     */
    public function getAccountSummary(): array
    {
        return $this->userService->accountSummary($this->currentUser());
    }

    #[LiveAction]
    public function proceedToEligibilityCheck(): void
    {
        if ($this->hasPassword()) {
            $this->currentView = self::VIEW_ELIGIBILITY;
        }
    }

    #[LiveAction]
    public function proceedToFinalConfirmation(): void
    {
        if ($this->isEligible()) {
            $this->currentView = self::VIEW_FINAL;
        }
    }

    #[LiveAction]
    public function goBack(): void
    {
        $this->currentView = self::VIEW_FINAL === $this->currentView ? self::VIEW_ELIGIBILITY : self::VIEW_NOTICE;
        $this->confirmationPassword = '';
        $this->clearValidation();
    }

    #[LiveAction]
    public function deleteUser(Security $security): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $user = $this->currentUser();
        if (!$this->isEligible()) {
            throw $this->createAccessDeniedException('Le compte a encore des ressources.');
        }
        $this->validate();

        $this->userService->deleteAccount($user);
        $security->logout(false);

        return $this->redirect('/');
    }

    #[Assert\Callback]
    public function validatePassword(ExecutionContextInterface $context): void
    {
        if ('' !== $this->confirmationPassword && !$this->userService->isPasswordValid($this->currentUser(), $this->confirmationPassword)) {
            $context->buildViolation('The password is incorrect.')->atPath('confirmationPassword')->addViolation();
        }
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page du compte demande un utilisateur connecté.');
        }

        return $user;
    }
}
