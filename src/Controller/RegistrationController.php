<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationType;
use App\Service\UserService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserService $userService,
        Security $security,
        #[Autowire('%env(bool:USER_REGISTRATION_ENABLED)%')]
        bool $registrationEnabled,
    ): Response {
        if (!$registrationEnabled) {
            return $this->render('security/register.html.twig', ['form' => null]);
        }

        $user = new User();
        $form = $this->createForm(RegistrationType::class, $user)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();
            $userService->register($user, $plainPassword, $request->getClientIp());

            return $security->login($user, 'form_login', 'main') ?? $this->redirectToRoute('overview');
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }
}
