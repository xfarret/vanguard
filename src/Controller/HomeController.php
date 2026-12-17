<?php

declare(strict_types=1);

namespace App\Controller;

use App\Backup\UpcomingBackupTasks;
use App\Dashboard\DashboardStatistics;
use App\Entity\User;
use App\Repository\BackupTaskLogRepository;
use App\Twig\LayoutExtension;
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
        DashboardStatistics $statistics,
        UpcomingBackupTasks $upcoming,
        BackupTaskLogRepository $logs,
        ClockInterface $clock,
        LayoutExtension $layout,
    ): Response {
        if (!$layout->userResources($user)['backup_tasks']) {
            return $this->render('home/get_started.html.twig');
        }

        $now = $clock->now();
        $today = $now->setTimezone(new \DateTimeZone($user->getTimezone()))->setTime(0, 0);
        $utc = new \DateTimeZone('UTC');

        return $this->render('home/overview.html.twig', [
            'backups_today' => $logs->countForUserBetween($user, $today->setTimezone($utc), $today->modify('+1 day -1 second')->setTimezone($utc))['total'],
            'success_rate' => $statistics->successRate($user),
            'monthly' => $statistics->backupsPerMonth($user),
            'types' => $statistics->tasksByType($user),
            'sizes' => $statistics->averageSizes($user),
            'upcoming' => $upcoming->forUser($user, $now),
        ]);
    }
}
