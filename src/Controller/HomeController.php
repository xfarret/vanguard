<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute('overview');
    }

    /**
     * Page provisoire : le tableau de bord est porté à l'étape 7.
     */
    #[Route('/overview', name: 'overview', methods: ['GET'])]
    public function overview(): Response
    {
        return $this->render('home/overview.html.twig');
    }
}
