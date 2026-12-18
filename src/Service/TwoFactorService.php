<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Mail\EmailFactory;
use App\Security\TwoFactor\TrustedDeviceManager;
use App\Security\TwoFactor\TwoFactorAuthentications;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;

/**
 * 2FA gérée depuis le profil (multi-factor-authentication-manager de Laravel).
 */
readonly class TwoFactorService
{
    public function __construct(
        private TwoFactorAuthentications $twoFactorAuthentications,
        private TrustedDeviceManager $trustedDeviceManager,
        private UserService $userService,
        private MailerInterface $mailer,
        private EmailFactory $emailFactory,
        #[Autowire(env: 'APP_NAME')]
        private string $appName,
    ) {
    }

    public function isEnabled(User $user): bool
    {
        return $this->twoFactorAuthentications->isEnabled($user);
    }

    /**
     * Nouveau secret, pas encore activé : le secret et son URI pour le QR code.
     *
     * @return array{secret: string, uri: string}
     */
    public function startSetup(User $user): array
    {
        $auth = $this->twoFactorAuthentications->create($user, $this->appName.':'.$user->getEmail());

        return ['secret' => $auth->getSharedSecret(), 'uri' => TwoFactorAuthentications::uri($auth)];
    }

    /**
     * Active la 2FA si le code de l'application est bon. Comme Laravel, l'appareil devient
     * de confiance et la connexion compte comme un passage de la 2FA.
     *
     * @return list<array{code: string, used_at: string|null}>|null les codes de secours, ou null si le code est faux
     */
    public function enable(User $user, string $code, ?string $ip): ?array
    {
        if (!$this->twoFactorAuthentications->confirm($user, $code)) {
            return null;
        }

        $this->userService->recordTwoFactorLogin($user, $ip);
        $this->trustedDeviceManager->addTrustedDevice($user, 'main');
        $this->mailer->send($this->emailFactory->twoFactorEnabled($user));

        return $this->twoFactorAuthentications->recoveryCodes($user);
    }

    public function disable(User $user): void
    {
        $this->twoFactorAuthentications->disable($user);
        $this->mailer->send($this->emailFactory->twoFactorDisabled($user));
    }

    /**
     * Codes de secours affichés : l'utilisateur est prévenu par mail.
     *
     * @return list<array{code: string, used_at: string|null}>
     */
    public function viewRecoveryCodes(User $user): array
    {
        $this->mailer->send($this->emailFactory->backupCodesViewed($user));

        return $this->twoFactorAuthentications->recoveryCodes($user);
    }

    /**
     * @return list<array{code: string, used_at: string|null}>|null null si la 2FA n'est pas activée
     */
    public function regenerateRecoveryCodes(User $user): ?array
    {
        if (!$this->isEnabled($user)) {
            return null;
        }
        $this->twoFactorAuthentications->generateRecoveryCodes($user);
        $this->mailer->send($this->emailFactory->backupCodesRegenerated($user));

        return $this->twoFactorAuthentications->recoveryCodes($user);
    }

    /**
     * Fichier texte des codes de secours (downloadBackupCodes() de Laravel), ou null sans code.
     */
    public function recoveryCodesFile(User $user): ?string
    {
        $codes = $this->twoFactorAuthentications->recoveryCodes($user);
        if ([] === $codes) {
            return null;
        }

        $content = "Your Vanguard Backup Codes:\n\n";
        foreach ($codes as $code) {
            $content .= $code['code'].(null !== $code['used_at'] ? ' (Used)' : '')."\n";
        }

        return $content;
    }
}
