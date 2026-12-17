<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Mail\EmailFactory;
use App\Manager\BackupDestinationManager;
use App\Manager\BackupTaskManager;
use App\Manager\RemoteServerManager;
use App\Manager\UserManager;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

readonly class UserService
{
    public function __construct(
        private UserManager $userManager,
        private BackupTaskManager $backupTaskManager,
        private BackupDestinationManager $backupDestinationManager,
        private RemoteServerManager $remoteServerManager,
        private UserPasswordHasherInterface $passwordHasher,
        private MailerInterface $mailer,
        private ResetPasswordHelperInterface $resetPasswordHelper,
        private UrlGeneratorInterface $urlGenerator,
        private LoggerInterface $logger,
        #[Autowire(env: 'APP_NAME')]
        private string $appName,
    ) {
    }

    /**
     * L'utilisateur a-t-il des tâches, des destinations, des serveurs ? La navigation
     * n'affiche que les sections qui ont du contenu, comme dans Laravel.
     *
     * @return array{backup_tasks: bool, backup_destinations: bool, remote_servers: bool}
     */
    public function userResources(User $user): array
    {
        return [
            'backup_tasks' => $this->backupTaskManager->existsForUser($user),
            'backup_destinations' => $this->backupDestinationManager->existsForUser($user),
            'remote_servers' => $this->remoteServerManager->existsForUser($user),
        ];
    }

    public function hasBackupTasks(User $user): bool
    {
        return $this->backupTaskManager->existsForUser($user);
    }

    public function register(User $user, string $plainPassword, ?string $ip): void
    {
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword))
            ->setRegistrationIp($ip);
        $this->userManager->save($user);
        $this->mailer->send(EmailFactory::welcome($user, $this->appName));
    }

    /**
     * Une adresse inconnue ne produit pas d'erreur : la page ne dit pas si le compte existe.
     */
    public function sendPasswordResetLink(string $email): void
    {
        $user = $this->userManager->findOneByEmail($email);
        if (null === $user) {
            return;
        }

        try {
            $token = $this->resetPasswordHelper->generateResetToken($user);
        } catch (ResetPasswordExceptionInterface $exception) {
            $this->logger->info('Password reset not sent: {reason}', ['reason' => $exception->getReason()]);

            return;
        }

        $this->mailer->send(new TemplatedEmail()
            ->to(new Address($user->getEmail(), $user->getName()))
            ->subject('Reset Password Notification')
            ->htmlTemplate('email/user/account/reset_password.html.twig')
            ->context([
                'reset_url' => $this->urlGenerator->generate('reset_password', ['token' => $token->getToken()], UrlGeneratorInterface::ABSOLUTE_URL),
                'expires_minutes' => intdiv($this->resetPasswordHelper->getTokenLifetime(), 60),
            ]));
    }

    public function resetPassword(User $user, string $token, string $plainPassword): void
    {
        $this->resetPasswordHelper->removeResetRequest($token);
        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $this->userManager->flush();
    }
}
