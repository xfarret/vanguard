<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Tag;
use App\Entity\User;
use App\Manager\TagManager;
use App\Security\OwnerVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/tags')]
final class TagController extends AbstractController
{
    #[Route('', name: 'tags.index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user, TagManager $tagManager, #[MapQueryParameter(name: 'tags')] int $page = 1): Response
    {
        return $this->render('tags/index.html.twig', [
            'tags' => $tagManager->paginateForUser($user, $page),
        ]);
    }

    #[Route('/create', name: 'tags.create', methods: ['GET'])]
    public function create(): Response
    {
        return $this->render('tags/form.html.twig');
    }

    #[Route('/edit/{tag}', name: 'tags.edit', methods: ['GET'])]
    #[IsGranted(OwnerVoter::UPDATE, 'tag')]
    public function edit(Tag $tag): Response
    {
        return $this->render('tags/form.html.twig', ['tag' => $tag]);
    }
}
