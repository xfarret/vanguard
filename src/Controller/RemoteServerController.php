<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\RemoteServer;
use App\Entity\User;
use App\Repository\RemoteServerRepository;
use App\Security\OwnerVoter;
use App\Ui\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/remote-servers')]
final class RemoteServerController extends AbstractController
{
    #[Route('', name: 'remote-servers.index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, RemoteServerRepository $servers, #[MapQueryParameter(name: 'remote-servers')] int $page = 1): Response
    {
        $query = $servers->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->andWhere('s.markedForDeletionAt IS NULL')
            ->setParameter('user', $user)
            ->orderBy('s.createdAt', \SortDirection::Descending)
            ->addOrderBy('s.id', \SortDirection::Descending);

        return $this->render('remote_servers/index.html.twig', [
            'servers' => Page::fromQuery($query, $page, $user->getPaginationCount(), 'remote-servers'),
        ]);
    }

    #[Route('/create', name: 'remote-servers.create', methods: ['GET'])]
    public function create(): Response
    {
        return $this->render('remote_servers/create.html.twig');
    }

    /**
     * Un serveur marqué pour suppression n'existe plus pour l'interface (EditController de Laravel).
     */
    #[Route('/edit/{remoteServer}', name: 'remote-servers.edit', methods: ['GET'])]
    public function edit(RemoteServer $remoteServer): Response
    {
        if ($remoteServer->getMarkedForDeletionAt() instanceof \DateTimeImmutable) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $remoteServer);

        return $this->render('remote_servers/edit.html.twig', ['server' => $remoteServer]);
    }
}
