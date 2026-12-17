<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\TwoFactorService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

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

    #[Route('/profile/mfa', name: 'profile.mfa', methods: ['GET'])]
    public function mfa(): Response
    {
        return $this->render('profile/mfa.html.twig');
    }

    #[Route('/profile/api', name: 'profile.api', methods: ['GET'])]
    public function api(): Response
    {
        return $this->render('profile/api.html.twig');
    }

    #[Route('/profile/connections', name: 'profile.connections', methods: ['GET'])]
    public function connections(): Response
    {
        return $this->render('profile/connections.html.twig');
    }

    #[Route('/profile/sessions', name: 'profile.sessions', methods: ['GET'])]
    public function sessions(): Response
    {
        return $this->render('profile/sessions.html.twig');
    }

    /**
     * Codes de secours en fichier texte (downloadBackupCodes() de Laravel).
     */
    #[Route('/profile/mfa/backup-codes', name: 'profile.mfa.backup-codes', methods: ['GET'])]
    public function downloadBackupCodes(#[CurrentUser] User $user, TwoFactorService $twoFactorService): Response
    {
        $content = $twoFactorService->recoveryCodesFile($user);
        if (null === $content) {
            throw $this->createNotFoundException('No backup codes available.');
        }

        $response = new Response($content, Response::HTTP_OK, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'vanguard-backup-codes.txt'));

        return $response;
    }
}
