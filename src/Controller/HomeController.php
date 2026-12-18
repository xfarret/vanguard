<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\BackupTaskService;
use App\Service\DashboardService;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        return $this->redirectToRoute('overview');
    }

    /**
     * Tableau de bord (OverviewController), ou les étapes de démarrage tant que
     * l'utilisateur n'a aucune tâche.
     */
    #[Route('/overview', name: 'overview', methods: ['GET'])]
    public function overview(
        #[CurrentUser] User $user,
        UserService $userService,
        DashboardService $dashboardService,
        BackupTaskService $backupTaskService,
        ClockInterface $clock,
    ): Response {
        if (!$userService->hasBackupTasks($user)) {
            return $this->render('home/get_started.html.twig');
        }

        return $this->render('home/overview.html.twig', [
            'backups_today' => $dashboardService->backupsToday($user),
            'success_rate' => $dashboardService->successRate($user),
            'monthly' => $dashboardService->backupsPerMonth($user),
            'types' => $dashboardService->tasksByType($user),
            'sizes' => $dashboardService->averageSizes($user),
            'upcoming' => $backupTaskService->upcomingForUser($user, $clock->now()),
        ]);
    }
}
