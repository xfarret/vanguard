<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Script;
use App\Entity\User;
use App\Repository\ScriptRepository;
use App\Security\OwnerVoter;
use App\Ui\Page;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/scripts')]
final class ScriptController extends AbstractController
{
    #[Route('', name: 'scripts.index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, ScriptRepository $scripts, #[MapQueryParameter(name: 'scripts')] int $page = 1): Response
    {
        $query = $scripts->createQueryBuilder('s')
            ->andWhere('s.user = :user')
            ->setParameter('user', $user)
            ->orderBy('s.createdAt', \SortDirection::Descending);

        return $this->render('scripts/index.html.twig', [
            'scripts' => Page::fromQuery($query, $page, $user->getPaginationCount(), 'scripts'),
        ]);
    }

    #[Route('/create', name: 'scripts.create', methods: ['GET'])]
    public function create(): Response
    {
        return $this->render('scripts/form.html.twig');
    }

    #[Route('/edit/{script}', name: 'scripts.edit', methods: ['GET'])]
    #[IsGranted(OwnerVoter::UPDATE, 'script')]
    public function edit(Script $script): Response
    {
        return $this->render('scripts/form.html.twig', ['script' => $script]);
    }
}
