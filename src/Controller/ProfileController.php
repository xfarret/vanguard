<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages du compte (profile.blade.php, account/remove-account.blade.php et pages Livewire
 * Profile\* de Laravel). Les formulaires sont des composants Live.
 */
final class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'profile', methods: ['GET'])]
    public function profile(): Response
    {
        return $this->render('profile/profile.html.twig');
    }

    #[Route('/profile/remove', name: 'account.remove-account', methods: ['GET'])]
    public function removeAccount(): Response
    {
        return $this->render('profile/remove_account.html.twig');
    }
}
