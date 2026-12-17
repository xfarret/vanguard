<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Form\ForgotPasswordType;
use App\Form\ResetPasswordType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * Mot de passe oublié. Contrairement à Laravel, la page ne dit pas si l'adresse a un
 * compte : le même message s'affiche dans les deux cas.
 */
final class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    private const string SENT = 'We have emailed your password reset link.';

    public function __construct(
        private readonly ResetPasswordHelperInterface $resetPasswordHelper,
    ) {
    }

    #[Route('/forgot-password', name: 'forgot_password', methods: ['GET', 'POST'])]
    public function request(Request $request, UserRepository $users, MailerInterface $mailer, LoggerInterface $logger): Response
    {
        $form = $this->createForm(ForgotPasswordType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var string $email */
            $email = $form->get('email')->getData();
            $user = $users->findOneBy(['email' => $email]);
            if ($user instanceof User) {
                try {
                    $token = $this->resetPasswordHelper->generateResetToken($user);
                    $mailer->send(new TemplatedEmail()
                        ->to(new Address($user->getEmail(), $user->getName()))
                        ->subject('Reset Password Notification')
                        ->htmlTemplate('email/user/account/reset_password.html.twig')
                        ->context([
                            'reset_url' => $this->generateUrl('reset_password', ['token' => $token->getToken()], UrlGeneratorInterface::ABSOLUTE_URL),
                            'expires_minutes' => intdiv($this->resetPasswordHelper->getTokenLifetime(), 60),
                        ]));
                } catch (ResetPasswordExceptionInterface $exception) {
                    $logger->info('Password reset not sent: {reason}', ['reason' => $exception->getReason()]);
                }
            }
            $this->addFlash('success', self::SENT);

            return $this->redirectToRoute('forgot_password');
        }

        return $this->render('security/forgot_password.html.twig', ['form' => $form]);
    }

    /**
     * Le jeton passe de l'URL à la session, pour ne pas fuiter par l'en-tête Referer.
     */
    #[Route('/reset-password/{token}', name: 'reset_password', defaults: ['token' => null], methods: ['GET', 'POST'])]
    public function reset(Request $request, UserPasswordHasherInterface $passwordHasher, EntityManagerInterface $entityManager, ?string $token = null): Response
    {
        if (null !== $token) {
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('reset_password');
        }

        $token = $this->getTokenFromSession();
        if (null === $token) {
            return $this->redirectToRoute('forgot_password');
        }

        try {
            /** @var User $user */
            $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface) {
            $this->addFlash('error', 'This password reset token is invalid.');

            return $this->redirectToRoute('forgot_password');
        }

        $form = $this->createForm(ResetPasswordType::class)->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $this->resetPasswordHelper->removeResetRequest($token);
            /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            $entityManager->flush();
            $this->cleanSessionAfterReset();
            $this->addFlash('success', 'Your password has been reset.');

            return $this->redirectToRoute('login');
        }

        return $this->render('security/reset_password.html.twig', ['form' => $form]);
    }
}
