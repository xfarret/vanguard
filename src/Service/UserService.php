<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Mail\EmailFactory;
use App\Manager\BackupDestinationManager;
use App\Manager\BackupTaskLogManager;
use App\Manager\BackupTaskManager;
use App\Manager\NotificationStreamManager;
use App\Manager\RemoteServerManager;
use App\Manager\TagManager;
use App\Manager\UserManager;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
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
        private BackupTaskLogManager $backupTaskLogManager,
        private TagManager $tagManager,
        private NotificationStreamManager $notificationStreamManager,
        private DashboardService $dashboardService,
        private ClockInterface $clock,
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

    public function findByCredentials(string $email, #[\SensitiveParameter] string $plainPassword): ?User
    {
        $user = $this->userManager->findOneByEmail($email);

        return null !== $user && $this->passwordHasher->isPasswordValid($user, $plainPassword) ? $user : null;
    }

    /**
     * Compteurs du profil de l'API (UserResource).
     *
     * @return array{tasks: int, active_tasks: int, finished_logs: int, logs_today: int, remote_servers: int, backup_destinations: int, tags: int, notification_streams: int}
     */
    public function statistics(User $user): array
    {
        return [
            'tasks' => $this->backupTaskManager->countForUser($user),
            'active_tasks' => $this->backupTaskManager->countReadyForUser($user),
            'finished_logs' => $this->backupTaskLogManager->countFinishedForUser($user),
            'logs_today' => $this->dashboardService->backupsToday($user),
            'remote_servers' => $this->remoteServerManager->countForUser($user),
            'backup_destinations' => $this->backupDestinationManager->countForUser($user),
            'tags' => $this->tagManager->countForUser($user),
            'notification_streams' => $this->notificationStreamManager->countForUser($user),
        ];
    }

    /**
     * Résumé de la semaine dernière (du lundi au vendredi) aux utilisateurs qui l'ont
     * demandé et qui ont eu des sauvegardes.
     *
     * @return int|null nombre de mails envoyés, null si personne ne l'a demandé
     */
    public function sendWeeklySummaries(): ?int
    {
        $users = $this->userManager->findOptedInToReceiveSummaryEmails();
        if ([] === $users) {
            return null;
        }

        $start = $this->clock->now()->modify('monday last week')->setTime(0, 0);
        $end = $start->modify('+4 days')->setTime(23, 59, 59, 999999);
        $sent = 0;
        foreach ($users as $user) {
            $counts = $this->backupTaskLogManager->countForUserBetween($user, $start, $end);
            if (0 === $counts['total']) {
                continue;
            }
            $this->mailer->send(EmailFactory::backupSummary($user, $start, $end, [
                'total_tasks' => $counts['total'],
                'successful_tasks' => $counts['successful'],
                'failed_tasks' => $counts['total'] - $counts['successful'],
                'success_rate' => $counts['successful'] / $counts['total'] * 100,
            ]));
            ++$sent;
        }

        return $sent;
    }

    /**
     * @return int nombre d'utilisateurs prévenus
     */
    public function sendOutdatedBackupCodesReminders(): int
    {
        $users = $this->userManager->findWithOutdatedBackupCodes();
        foreach ($users as $user) {
            $this->mailer->send(EmailFactory::longstandingBackupCodes($user));
        }

        return \count($users);
    }

    /**
     * Arrête le mode silencieux qui se termine aujourd'hui et prévient l'utilisateur.
     *
     * @return list<User> les utilisateurs concernés
     */
    public function endExpiredQuietModes(): array
    {
        $users = $this->userManager->findWithQuietModeEndingByToday();
        foreach ($users as $user) {
            $user->setQuietUntil(null);
            $this->userManager->flush();
            $this->mailer->send(EmailFactory::quietModeExpired($user));
        }

        return $users;
    }

    public function recordLogin(User $user, ?string $ip): void
    {
        $user->setMostRecentLoginIp($ip)->setLastLoginAt($this->clock->now());
        $this->userManager->flush();
    }

    public function recordTwoFactorLogin(User $user, ?string $ip): void
    {
        $user->setLastTwoFactorAt($this->clock->now())->setLastTwoFactorIp($ip);
        $this->userManager->flush();
    }
}
