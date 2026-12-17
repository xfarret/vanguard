<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\NotificationStream;
use App\Entity\User;
use App\Repository\BackupTaskNotificationStreamRepository;
use App\Repository\NotificationStreamRepository;
use App\Security\OwnerVoter;
use App\Ui\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/notification-streams')]
final class NotificationStreamController extends AbstractController
{
    #[Route('', name: 'notification-streams.index', methods: ['GET'])]
    public function index(
        #[CurrentUser] User $user,
        NotificationStreamRepository $streams,
        BackupTaskNotificationStreamRepository $links,
        #[MapQueryParameter(name: 'notification-streams')] int $page = 1,
    ): Response {
        $query = $streams->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->setParameter('user', $user)
            ->orderBy('s.id', \SortDirection::Descending);
        $streamsPage = Page::fromQuery($query, $page, $user->getPaginationCount(), 'notification-streams');

        return $this->render('notification_streams/index.html.twig', [
            'streams' => $streamsPage,
            'usage' => $links->countTasksPerStream(array_values(array_filter($streamsPage->items, static fn (mixed $stream): bool => $stream instanceof NotificationStream))),
        ]);
    }

    #[Route('/create', name: 'notification-streams.create', methods: ['GET'])]
    public function create(): Response
    {
        return $this->render('notification_streams/form.html.twig');
    }

    #[Route('/edit/{notificationStream}', name: 'notification-streams.edit', methods: ['GET'])]
    #[IsGranted(OwnerVoter::UPDATE, 'notificationStream')]
    public function edit(NotificationStream $notificationStream): Response
    {
        return $this->render('notification_streams/form.html.twig', ['stream' => $notificationStream]);
    }
}
