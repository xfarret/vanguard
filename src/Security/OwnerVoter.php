<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\BackupDestination;
use App\Entity\BackupTask;
use App\Entity\NotificationStream;
use App\Entity\RemoteServer;
use App\Entity\Script;
use App\Entity\Tag;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Les six policies de Laravel : seul le propriétaire voit, modifie ou supprime une
 * ressource. Les raisons du refus sont celles de Laravel.
 *
 * @extends Voter<string, BackupDestination|BackupTask|NotificationStream|RemoteServer|Script|Tag>
 */
final class OwnerVoter extends Voter
{
    public const string VIEW = 'view';
    public const string UPDATE = 'update';
    public const string DELETE = 'delete';
    public const string FORCE_DELETE = 'forceDelete';

    private const array RESOURCES = [
        BackupTask::class => 'backup task',
        NotificationStream::class => 'notification stream',
        RemoteServer::class => 'remote server',
        Script::class => 'script',
        Tag::class => 'tag',
    ];

    protected function supports(string $attribute, mixed $subject): bool
    {
        if ($subject instanceof BackupDestination) {
            return \in_array($attribute, [self::VIEW, self::UPDATE, self::DELETE, self::FORCE_DELETE], true);
        }

        return \in_array($attribute, [self::VIEW, self::UPDATE, self::FORCE_DELETE], true)
            && \is_object($subject) && isset(self::RESOURCES[$subject::class]);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if ($user instanceof User && $subject->getUser()->getId() === $user->getId()) {
            return true;
        }

        $vote?->addReason(self::reason($attribute, $subject));

        return false;
    }

    private static function reason(string $attribute, BackupDestination|BackupTask|NotificationStream|RemoteServer|Script|Tag $subject): string
    {
        if ($subject instanceof BackupDestination) {
            $action = self::FORCE_DELETE === $attribute ? 'force delete' : $attribute;

            return \sprintf('You do not have permission to %s this backup destination.', $action);
        }

        return \sprintf('You do not own this %s.', self::RESOURCES[$subject::class]);
    }
}
