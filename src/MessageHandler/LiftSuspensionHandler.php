<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Mail\EmailFactory;
use App\Message\LiftSuspension;
use App\Repository\UserSuspensionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Remplace LiftSuspensionsOnUserJob.
 */
#[AsMessageHandler]
final readonly class LiftSuspensionHandler
{
    public function __construct(
        private UserSuspensionRepository $suspensions,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(LiftSuspension $message): void
    {
        $suspension = $this->suspensions->find($message->suspensionId);
        if (null === $suspension || null !== $suspension->getLiftedAt()) {
            $this->logger->warning('Unsuspending user "{id}" does not exist.', ['id' => $message->suspensionId]);

            return;
        }
        if (null !== $suspension->getNotifyUserUponSuspensionBeingLiftedAt()) {
            $this->mailer->send(EmailFactory::suspensionLifted($suspension->getUser()));
        }
        $suspension->setLiftedAt($this->clock->now());
        $this->entityManager->flush();
    }
}
