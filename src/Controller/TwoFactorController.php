<?php

declare(strict_types=1);

namespace App\Controller;

use Scheb\TwoFactorBundle\Controller\FormController;
use Scheb\TwoFactorBundle\Security\Authentication\Token\TwoFactorTokenInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TwoFactorController extends AbstractController
{
    /**
     * Formulaire de scheb/2fa. Un utilisateur sans code à saisir va au tableau de bord,
     * comme dans Laravel, au lieu de recevoir une erreur 403.
     */
    #[Route('/two-factor-challenge', name: '2fa_login', methods: ['GET'])]
    public function challenge(
        Request $request,
        Security $security,
        #[Autowire(service: 'scheb_two_factor.form_controller')]
        FormController $form,
    ): Response {
        if (!$security->getToken() instanceof TwoFactorTokenInterface) {
            return $this->redirectToRoute('overview');
        }

        return $form->form($request);
    }
}
