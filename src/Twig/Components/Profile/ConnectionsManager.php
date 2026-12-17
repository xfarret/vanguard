<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Security\OAuth\OAuthAccounts;
use App\Security\OAuth\OAuthProviders;
use App\Twig\Components\Toasts;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Comptes GitHub, GitLab et Bitbucket liés au profil (ConnectionsPage de Laravel).
 */
#[AsLiveComponent]
final class ConnectionsManager extends AbstractController
{
    use DefaultActionTrait;
    use Toasts;

    public const array DESCRIPTIONS = [
        'github' => 'Connect your GitHub account for seamless integration.',
        'gitlab' => 'Link your GitLab account for extended functionality.',
        'bitbucket' => 'Attach your Bitbucket account to unlock additional features.',
    ];

    public function __construct(
        private readonly OAuthAccounts $accounts,
        private readonly OAuthProviders $providers,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Fournisseurs configurés, avec l'état du compte lié.
     *
     * @return list<array{provider: string, name: string, description: string, connected: bool, refreshable: bool, account: array{username: string|null, link: string|null, avatar_url: string|null}|null}>
     */
    public function getProviders(): array
    {
        $user = $this->currentUser();
        $connected = $this->accounts->connectedProviders($user);
        $providers = [];
        foreach ($this->providers->configured() as $provider) {
            $isConnected = \in_array($provider, $connected, true);
            $providers[] = [
                'provider' => $provider,
                'name' => OAuthProviders::NAMES[$provider],
                'description' => self::DESCRIPTIONS[$provider],
                'connected' => $isConnected,
                'refreshable' => $isConnected && $this->accounts->hasRefreshToken($user, $provider),
                'account' => $isConnected ? $this->accounts->accountDetails($user, $provider) : null,
            ];
        }

        return $providers;
    }

    #[LiveAction]
    public function connect(#[LiveArg] string $provider): ?Response
    {
        if (!isset(OAuthProviders::NAMES[$provider])) {
            $this->toast('error', $this->translator->trans('Unsupported provider: :provider', [':provider' => $provider]));

            return null;
        }

        return $this->redirectToRoute('oauth_redirect', ['provider' => $provider]);
    }

    #[LiveAction]
    public function disconnect(#[LiveArg] string $provider): void
    {
        if ($this->accounts->unlink($this->currentUser(), $provider)) {
            $this->toast('success', $this->translator->trans(':provider account unlinked successfully!', [':provider' => ucfirst($provider)]));

            return;
        }

        $this->toast('error', $this->translator->trans('No active connection found for :provider.', [':provider' => $provider]));
    }

    #[LiveAction]
    public function refresh(#[LiveArg] string $provider): void
    {
        try {
            $refreshed = $this->accounts->refresh($this->currentUser(), $provider);
        } catch (\Exception $exception) {
            $this->logger->error('OAuth token refresh failed', ['provider' => $provider, 'exception' => $exception]);
            $this->toast('error', $this->translator->trans('Failed to refresh token. Please try re-linking your account.'));

            return;
        }

        if (!$refreshed) {
            $this->toast('error', $this->translator->trans('Unable to refresh token. Please re-link your account.'));

            return;
        }

        $this->toast('success', $this->translator->trans(':provider token refreshed successfully!', [':provider' => ucfirst($provider)]));
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page des connexions demande un utilisateur connecté.');
        }

        return $user;
    }
}
