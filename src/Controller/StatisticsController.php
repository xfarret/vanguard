<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\DashboardService;
use App\Service\StatisticsService;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class StatisticsController extends AbstractController
{
    #[Route('/statistics', name: 'statistics', methods: ['GET'])]
    public function __invoke(
        #[CurrentUser] User $user,
        UserService $userService,
        StatisticsService $statisticsService,
        DashboardService $dashboardService,
    ): Response {
        if (!$userService->hasBackupTasks($user)) {
            return $this->render('statistics/index.html.twig', ['has_tasks' => false]);
        }

        return $this->render('statistics/index.html.twig', [
            'has_tasks' => true,
            'volumes' => $statisticsService->backedUpVolumes($user),
            'resources' => $statisticsService->resources($user),
            'backups_per_day' => $statisticsService->backupsPerDay($user),
            'success_rate' => $dashboardService->successRate($user),
            'average_sizes' => $statisticsService->averageSizeByType($user),
            'completion_time' => $statisticsService->completionTime($user),
            'api_usage' => $statisticsService->apiUsage($user),
        ]);
    }
}
