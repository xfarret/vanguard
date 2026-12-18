<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\OAuth\OAuthAccounts;
use App\Security\OAuth\OAuthProviders;
use KnpU\OAuth2ClientBundle\Exception\InvalidStateException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Connexion et liaison avec GitHub, GitLab et Bitbucket. Le retour d'un visiteur non
 * connecté passe par App\Security\OAuthAuthenticator.
 */
#[Route('/auth/{provider}', requirements: ['provider' => 'github|gitlab|bitbucket'])]
final class OAuthController extends AbstractController
{
    public function __construct(
        private readonly OAuthProviders $providers,
    ) {
    }

    #[Route('', name: 'oauth_redirect', methods: ['GET'])]
    public function redirectToProvider(string $provider): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        return $this->providers->redirect($provider);
    }

    /**
     * Un utilisateur connecté lie un compte à son profil.
     */
    #[Route('/callback', name: 'oauth_callback', methods: ['GET'])]
    public function callback(string $provider, #[CurrentUser] ?User $user, OAuthAccounts $accounts, LoggerInterface $logger): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if (!$user instanceof User) {
            throw new NotFoundHttpException();
        }

        try {
            $profile = $this->providers->fetchProfile($provider);
        } catch (InvalidStateException) {
            $this->addFlash('error', new TranslatableMessage('{provider} connection was cancelled or invalid. Please try again if you want to connect your account.', ['provider' => OAuthProviders::NAMES[$provider]]));

            return $this->redirectToRoute('login');
        } catch (\Exception $exception) {
            $logger->error(OAuthProviders::NAMES[$provider].' connection error', ['error' => $exception->getMessage()]);
            $this->addFlash('error', new TranslatableMessage('An error occurred while connecting to {provider}. Please try again later.', ['provider' => OAuthProviders::NAMES[$provider]]));

            return $this->redirectToRoute('login');
        }
        $owner = $accounts->linkedUser($profile);
        if ($owner instanceof User) {
            // Laravel connectait alors l'utilisateur du compte lié, même s'il en était un autre.
            if ($owner->getId() !== $user->getId()) {
                $this->addFlash('error', 'This '.OAuthProviders::NAMES[$provider].' account is already linked to another user.');
            }

            return $this->redirectToRoute('overview');
        }
        $accounts->link($user, $profile);
        $this->addFlash('success', ucfirst($provider).' account successfully linked to your profile.');

        return $this->redirect('/profile/connections');
    }
}
