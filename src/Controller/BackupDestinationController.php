<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\BackupDestination;
use App\Entity\User;
use App\Repository\BackupDestinationRepository;
use App\Security\OwnerVoter;
use App\Ui\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/backup-destinations')]
final class BackupDestinationController extends AbstractController
{
    #[Route('', name: 'backup-destinations.index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, BackupDestinationRepository $destinations, #[MapQueryParameter(name: 'backup-destinations')] int $page = 1): Response
    {
        $query = $destinations->createQueryBuilder('d')
            ->andWhere('d.user = :user')
            ->setParameter('user', $user)
            ->orderBy('d.createdAt', \SortDirection::Descending)
            ->addOrderBy('d.id', \SortDirection::Descending);

        return $this->render('backup_destinations/index.html.twig', [
            'destinations' => Page::fromQuery($query, $page, $user->getPaginationCount(), 'backup-destinations'),
        ]);
    }

    #[Route('/create', name: 'backup-destinations.create', methods: ['GET'])]
    public function create(): Response
    {
        return $this->render('backup_destinations/create.html.twig');
    }

    #[Route('/edit/{backupDestination}', name: 'backup-destinations.edit', methods: ['GET'])]
    #[IsGranted(OwnerVoter::UPDATE, 'backupDestination')]
    public function edit(BackupDestination $backupDestination): Response
    {
        return $this->render('backup_destinations/edit.html.twig', ['destination' => $backupDestination]);
    }
}
