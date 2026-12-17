<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Api\Resource\UserResource;
use App\Service\UserService;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<UserResource>
 */
final readonly class UserProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private UserService $userService,
        private Security $security,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): UserResource
    {
        $user = $this->lookup->user();
        $statistics = $this->userService->statistics($user);

        return new UserResource(
            (int) $user->getId(),
            [
                'name' => $user->getName(),
                'first_name' => $user->getFirstName(),
                'last_name' => $user->getLastName(),
                'email' => $user->getEmail(),
                'avatar_url' => $user->gravatar(200),
            ],
            [
                'timezone' => $user->getTimezone(),
                'language' => $user->getLanguage(),
                'is_admin' => $this->security->isGranted('ROLE_ADMIN'),
                'weekly_summary_enabled' => $user->isOptedInForWeeklySummary(),
            ],
            [
                'total' => $statistics['tasks'],
                'active' => $statistics['active_tasks'],
                'logs' => [
                    'total' => $statistics['finished_logs'],
                    'today' => $statistics['logs_today'],
                ],
            ],
            [
                'remote_servers' => $statistics['remote_servers'],
                'backup_destinations' => $statistics['backup_destinations'],
                'tags' => $statistics['tags'],
                'notification_streams' => $statistics['notification_streams'],
            ],
            [
                'account_created' => $user->getCreatedAt()?->format(\DateTimeInterface::ATOM),
            ],
        );
    }
}
