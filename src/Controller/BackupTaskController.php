<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Repository\BackupTaskRepository;
use App\Security\OwnerVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/backup-tasks')]
final class BackupTaskController extends AbstractController
{
    #[Route('', name: 'backup-tasks.index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, BackupTaskRepository $tasks): Response
    {
        return $this->render('backup_tasks/index.html.twig', ['hasTasks' => $tasks->count(['user' => $user]) > 0]);
    }

    #[Route('/create', name: 'backup-tasks.create', methods: ['GET'])]
    public function create(): Response
    {
        return $this->render('backup_tasks/create.html.twig');
    }

    #[Route('/edit/{backupTask}', name: 'backup-tasks.edit', methods: ['GET'])]
    #[IsGranted(OwnerVoter::UPDATE, 'backupTask')]
    public function edit(BackupTask $backupTask): Response
    {
        return $this->render('backup_tasks/edit.html.twig', ['task' => $backupTask]);
    }
}
