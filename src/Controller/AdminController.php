<?php

declare(strict_types=1);

namespace App\Controller;

use App\Security\AdminVoter;
use App\Service\InstanceService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Pages d'administration. Comme Laravel, un utilisateur qui n'est pas administrateur
 * reçoit une page 404.
 */
#[IsGranted(AdminVoter::ROLE, statusCode: 404)]
#[Route('/admin')]
final class AdminController extends AbstractController
{
    #[Route('/instance-details', name: 'admin.instance-details', methods: ['GET'])]
    public function instanceDetails(Request $request, InstanceService $instanceService): Response
    {
        return $this->render('admin/instance_details.html.twig', [
            'details' => $instanceService->details($request->getHost(), $request->server->getString('SERVER_SOFTWARE') ?: null),
        ]);
    }

    #[Route('/ip-checker/{ipAddress?}', name: 'admin.ip-checker', methods: ['GET'])]
    public function ipChecker(?string $ipAddress): Response
    {
        return $this->render('admin/ip_checker.html.twig', ['ip_address' => $ipAddress]);
    }
}
