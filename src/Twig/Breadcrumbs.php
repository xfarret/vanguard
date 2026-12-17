<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Repository\BackupTaskRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * Fil d'Ariane de chaque page, repris de routes/breadcrumbs.php (diglactic/laravel-breadcrumbs).
 * Une page de modification garde l'identifiant de la route courante dans son lien.
 */
final readonly class Breadcrumbs
{
    /**
     * Route => [titre, route parente].
     */
    private const array TRAILS = [
        'profile' => ['My Profile', null],
        'account.remove-account' => ['Delete Account', 'profile'],
        'backup-tasks.index' => ['Backup Tasks', null],
        'backup-tasks.create' => ['Add Backup Task', 'backup-tasks.index'],
        'backup-tasks.edit' => ['Update Backup Task', 'backup-tasks.index'],
        'backup-destinations.index' => ['Backup Destinations', null],
        'backup-destinations.create' => ['Add Backup Destination', 'backup-destinations.index'],
        'backup-destinations.edit' => ['Update Backup Destination', 'backup-destinations.index'],
        'remote-servers.index' => ['Remote Servers', null],
        'remote-servers.create' => ['Add Remote Server', 'remote-servers.index'],
        'remote-servers.edit' => ['Update Remote Server', 'remote-servers.index'],
        'tags.index' => ['Manage Tags', 'profile'],
        'tags.create' => ['Create Tag', 'tags.index'],
        'tags.edit' => ['Update Tag', 'tags.index'],
        'scripts.index' => ['Manage Scripts', 'profile'],
        'scripts.create' => ['Create Script', 'scripts.index'],
        'scripts.edit' => ['Update Script', 'scripts.index'],
        'notification-streams.index' => ['Notification Streams', 'profile'],
        'notification-streams.create' => ['Create Notification Stream', 'notification-streams.index'],
        'notification-streams.edit' => ['Update Notification Stream', 'notification-streams.index'],
        'statistics' => ['Statistics', null],
        'profile.api' => ['API Tokens', 'profile'],
        'profile.mfa' => ['Two-Factor Authentication', 'profile'],
        'profile.sessions' => ['Active Sessions', 'profile'],
        'profile.quiet-mode' => ['Quiet Mode', 'profile'],
        'profile.connections' => ['Connections', 'profile'],
        'profile.help' => ['Help Centre', 'profile'],
        'profile.audit-logs' => ['Audit Logs', 'profile'],
        'profile.year-in-review' => ['Year in Review', 'profile'],
        'admin.instance-details' => ['Instance Details', null],
        'admin.users' => ['Users', null],
        'admin.ip-checker' => ['IP Checker', null],
    ];

    public function __construct(
        private RequestStack $requestStack,
        private UrlGeneratorInterface $urlGenerator,
        private TranslatorInterface $translator,
        private Security $security,
        private BackupTaskRepository $tasks,
    ) {
    }

    /**
     * @return list<array{title: string, url: string}>
     */
    #[AsTwigFunction('breadcrumbs')]
    public function trail(): array
    {
        $request = $this->requestStack->getMainRequest();
        $route = $request?->attributes->getString('_route');
        if (!$request instanceof \Symfony\Component\HttpFoundation\Request || 'overview' === $route) {
            return $request instanceof \Symfony\Component\HttpFoundation\Request ? [$this->overview()] : [];
        }

        $trail = [];
        $parameters = $request->attributes->get('_route_params', []);
        while (null !== $route && isset(self::TRAILS[$route])) {
            [$title, $parent] = self::TRAILS[$route];
            array_unshift($trail, [
                'title' => $this->translator->trans($title),
                'url' => $this->urlGenerator->generate($route, str_ends_with($route, '.edit') ? $parameters : []),
            ]);
            $route = $parent;
        }

        return $trail;
    }

    /**
     * @return array{title: string, url: string}
     */
    private function overview(): array
    {
        $user = $this->security->getUser();
        $hasTasks = $user instanceof User && null !== $this->tasks->findOneBy(['user' => $user]);

        return [
            'title' => $this->translator->trans($hasTasks ? 'Overview' : 'Steps to Get Started'),
            'url' => $this->urlGenerator->generate('overview'),
        ];
    }
}
