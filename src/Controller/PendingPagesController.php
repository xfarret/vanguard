<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages de l'interface Laravel pas encore portées (étape 7), avec leurs chemins et leurs
 * noms de route : la navigation peut déjà y renvoyer. Chaque route quitte cette classe
 * quand sa page est portée.
 */
final class PendingPagesController extends AbstractController
{
    #[Route('/profile', name: 'profile', methods: ['GET'])]
    #[Route('/profile/remove', name: 'account.remove-account', methods: ['GET'])]
    #[Route('/remote-servers', name: 'remote-servers.index', methods: ['GET'])]
    #[Route('/remote-servers/create', name: 'remote-servers.create', methods: ['GET'])]
    #[Route('/remote-servers/edit/{id}', name: 'remote-servers.edit', methods: ['GET'])]
    #[Route('/backup-destinations', name: 'backup-destinations.index', methods: ['GET'])]
    #[Route('/backup-destinations/create', name: 'backup-destinations.create', methods: ['GET'])]
    #[Route('/backup-destinations/edit/{id}', name: 'backup-destinations.edit', methods: ['GET'])]
    #[Route('/backup-tasks', name: 'backup-tasks.index', methods: ['GET'])]
    #[Route('/backup-tasks/create', name: 'backup-tasks.create', methods: ['GET'])]
    #[Route('/backup-tasks/edit/{id}', name: 'backup-tasks.edit', methods: ['GET'])]
    #[Route('/tags', name: 'tags.index', methods: ['GET'])]
    #[Route('/tags/create', name: 'tags.create', methods: ['GET'])]
    #[Route('/tags/edit/{id}', name: 'tags.edit', methods: ['GET'])]
    #[Route('/scripts', name: 'scripts.index', methods: ['GET'])]
    #[Route('/scripts/create', name: 'scripts.create', methods: ['GET'])]
    #[Route('/scripts/edit/{id}', name: 'scripts.edit', methods: ['GET'])]
    #[Route('/notification-streams', name: 'notification-streams.index', methods: ['GET'])]
    #[Route('/notification-streams/create', name: 'notification-streams.create', methods: ['GET'])]
    #[Route('/notification-streams/edit/{id}', name: 'notification-streams.edit', methods: ['GET'])]
    #[Route('/statistics', name: 'statistics', methods: ['GET'])]
    #[Route('/profile/api', name: 'profile.api', methods: ['GET'])]
    #[Route('/profile/mfa', name: 'profile.mfa', methods: ['GET'])]
    #[Route('/profile/sessions', name: 'profile.sessions', methods: ['GET'])]
    #[Route('/profile/quiet-mode', name: 'profile.quiet-mode', methods: ['GET'])]
    #[Route('/profile/connections', name: 'profile.connections', methods: ['GET'])]
    #[Route('/profile/help', name: 'profile.help', methods: ['GET'])]
    #[Route('/profile/audit-logs', name: 'profile.audit-logs', methods: ['GET'])]
    #[Route('/profile/year-in-review', name: 'profile.year-in-review', methods: ['GET'])]
    #[Route('/admin/instance-details', name: 'admin.instance-details', methods: ['GET'])]
    #[Route('/admin/users', name: 'admin.users', methods: ['GET'])]
    #[Route('/admin/ip-checker/{ipAddress?}', name: 'admin.ip-checker', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('pending_page.html.twig');
    }
}
