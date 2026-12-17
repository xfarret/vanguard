<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\AuditLogService;
use App\Service\TwoFactorService;
use App\Service\VanguardService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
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
     * Bilan de l'année, ouvert du 1er décembre au 1er janvier quand YEAR_IN_REVIEW est actif
     * (YearInReviewPage de Laravel).
     */
    #[Route('/profile/year-in-review', name: 'profile.year-in-review', methods: ['GET'])]
    public function yearInReview(VanguardService $vanguardService): Response
    {
        if (!$vanguardService->yearInReviewActive()) {
            $this->addFlash('error', 'Sorry! You cannot view your Year in Review at this time. Please check back later.');

            return $this->redirectToRoute('profile');
        }

        return $this->render('profile/year_in_review.html.twig');
    }

    #[Route('/profile/help', name: 'profile.help', methods: ['GET'])]
    public function help(VanguardService $vanguardService): Response
    {
        return $this->render('profile/help.html.twig', ['official_instance' => $vanguardService->isOfficialInstance()]);
    }

    #[Route('/profile/quiet-mode', name: 'profile.quiet-mode', methods: ['GET'])]
    public function quietMode(): Response
    {
        return $this->render('profile/quiet_mode.html.twig');
    }

    #[Route('/profile/audit-logs', name: 'profile.audit-logs', methods: ['GET'])]
    public function auditLogs(): Response
    {
        return $this->render('profile/audit_logs.html.twig');
    }

    /**
     * Export du journal d'audit (export() de AuditLogPage), avec la recherche en cours.
     */
    #[Route('/profile/audit-logs/export', name: 'profile.audit-logs.export', methods: ['GET'])]
    public function exportAuditLogs(
        #[CurrentUser] User $user,
        AuditLogService $auditLogService,
        #[MapQueryParameter] string $search = '',
        #[MapQueryParameter] string $format = 'csv',
    ): Response {
        if (!\in_array($format, AuditLogService::EXPORT_FORMATS, true)) {
            throw $this->createNotFoundException('Unknown export format.');
        }

        $response = new Response($auditLogService->export($user, $search, $format), Response::HTTP_OK, ['Content-Type' => 'csv' === $format ? 'text/csv; charset=UTF-8' : 'application/json']);
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, 'audit_logs.'.$format));

        return $response;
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
