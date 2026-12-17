<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Service\TwoFactorService;
use App\Service\UserService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * 2FA depuis le profil (multi-factor-authentication-manager de Laravel) : activation par
 * l'application, désactivation, codes de secours.
 */
#[AsLiveComponent]
final class TwoFactorManager extends AbstractController
{
    use DefaultActionTrait;
    use Toasts;

    public const string VIEW_METHODS = 'methods';
    public const string VIEW_SETUP = 'setup-app';
    public const string VIEW_SUCCESS = 'success';
    public const string VIEW_BACKUP_CODES = 'backup-codes';

    #[LiveProp]
    public string $currentView = self::VIEW_METHODS;

    /**
     * Action à faire après la confirmation du mot de passe.
     */
    #[LiveProp]
    public string $confirmationAction = '';

    #[LiveProp(writable: true)]
    public string $verificationCode = '';

    /**
     * Mot de passe des modales. Une propriété Live nommée « password » ne reçoit pas sa
     * valeur dans les tests, d'où ce nom.
     */
    #[LiveProp(writable: true)]
    public string $confirmationPassword = '';

    #[LiveProp]
    public ?string $twoFactorSecret = null;

    #[LiveProp]
    public ?string $twoFactorUri = null;

    /**
     * @var list<array{code: string, used_at: string|null}>
     */
    #[LiveProp]
    public array $backupCodes = [];

    /**
     * Erreur de chaque champ, après la dernière action.
     *
     * @var array<string, string>
     */
    #[LiveProp]
    public array $errors = [];

    public function __construct(
        private readonly TwoFactorService $twoFactorService,
        private readonly UserService $userService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->twoFactorService->isEnabled($this->currentUser());
    }

    #[LiveAction]
    public function startSetup(): void
    {
        $setup = $this->twoFactorService->startSetup($this->currentUser());
        $this->twoFactorSecret = $setup['secret'];
        $this->twoFactorUri = $setup['uri'];
        $this->verificationCode = '';
        $this->errors = [];
        $this->currentView = self::VIEW_SETUP;
    }

    #[LiveAction]
    public function enable(RequestStack $requestStack): void
    {
        $this->errors = [];
        if (1 !== preg_match('/^\d{6}$/', $this->verificationCode)) {
            $this->errors['verificationCode'] = $this->translator->trans('The verification code must be 6 digits.');

            return;
        }

        $codes = $this->twoFactorService->enable($this->currentUser(), $this->verificationCode, $requestStack->getMainRequest()?->getClientIp());
        if (null === $codes) {
            $this->errors['verificationCode'] = $this->translator->trans('The provided two factor authentication code was invalid.');

            return;
        }

        $this->backupCodes = $codes;
        $this->twoFactorSecret = null;
        $this->twoFactorUri = null;
        $this->verificationCode = '';
        $this->currentView = self::VIEW_SUCCESS;
    }

    #[LiveAction]
    public function disable(): void
    {
        if (!$this->checkPassword()) {
            return;
        }

        $this->twoFactorService->disable($this->currentUser());
        $this->backupCodes = [];
        $this->currentView = self::VIEW_METHODS;
        $this->dispatchBrowserEvent('close-modal', ['name' => 'confirm-disable-2fa']);
        $this->toast('success', $this->translator->trans('Two-factor authentication has been disabled.'));
    }

    #[LiveAction]
    public function goBackToMethods(): void
    {
        $this->currentView = self::VIEW_METHODS;
        $this->verificationCode = '';
        $this->twoFactorSecret = null;
        $this->twoFactorUri = null;
        $this->backupCodes = [];
        $this->errors = [];
    }

    /**
     * Depuis la liste des méthodes, le mot de passe est demandé avant d'afficher les codes.
     */
    #[LiveAction]
    public function viewBackupCodes(): void
    {
        if (self::VIEW_METHODS === $this->currentView) {
            $this->askPassword('viewBackupCodes');

            return;
        }
        $this->loadBackupCodes();
    }

    /**
     * Depuis les codes affichés, une confirmation suffit ; ailleurs, le mot de passe est demandé.
     */
    #[LiveAction]
    public function regenerateBackupCodes(): void
    {
        if (self::VIEW_BACKUP_CODES === $this->currentView) {
            $this->dispatchBrowserEvent('open-modal', ['name' => 'confirm-regenerate']);

            return;
        }
        $this->askPassword('regenerateBackupCodes');
    }

    #[LiveAction]
    public function confirmPassword(): void
    {
        if (!$this->checkPassword()) {
            return;
        }

        $action = $this->confirmationAction;
        $this->confirmationAction = '';
        $this->dispatchBrowserEvent('close-modal', ['name' => 'confirm-password']);
        if ('viewBackupCodes' === $action) {
            $this->loadBackupCodes();
        } elseif ('regenerateBackupCodes' === $action) {
            $this->performRegenerateBackupCodes();
        }
    }

    #[LiveAction]
    public function performRegenerateBackupCodes(): void
    {
        $codes = $this->twoFactorService->regenerateRecoveryCodes($this->currentUser());
        if (null === $codes) {
            $this->toast('error', $this->translator->trans('Two-factor authentication is not enabled.'));

            return;
        }

        $this->backupCodes = $codes;
        $this->currentView = self::VIEW_BACKUP_CODES;
        $this->dispatchBrowserEvent('close-modal', ['name' => 'confirm-regenerate']);
        $this->toast('success', $this->translator->trans('Your backup codes have been regenerated.'));
    }

    #[LiveAction]
    public function confirmBackupCodes(): void
    {
        $this->backupCodes = [];
        $this->currentView = self::VIEW_METHODS;
    }

    private function loadBackupCodes(): void
    {
        $this->backupCodes = $this->twoFactorService->viewRecoveryCodes($this->currentUser());
        $this->currentView = self::VIEW_BACKUP_CODES;
    }

    private function askPassword(string $action): void
    {
        $this->confirmationAction = $action;
        $this->confirmationPassword = '';
        $this->errors = [];
        $this->dispatchBrowserEvent('open-modal', ['name' => 'confirm-password']);
    }

    /**
     * Vide le mot de passe et note l'erreur, comme la règle « current_password » de Laravel.
     */
    private function checkPassword(): bool
    {
        $password = $this->confirmationPassword;
        $this->confirmationPassword = '';
        $this->errors = [];
        if ('' === $password) {
            $this->errors['confirmationPassword'] = $this->translator->trans('The password field is required.');

            return false;
        }
        if (!$this->userService->isPasswordValid($this->currentUser(), $password)) {
            $this->errors['confirmationPassword'] = $this->translator->trans('The password is incorrect.');

            return false;
        }

        return true;
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page de la 2FA demande un utilisateur connecté.');
        }

        return $user;
    }
}
