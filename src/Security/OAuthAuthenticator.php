<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\OAuth\OAuthAccounts;
use App\Security\OAuth\OAuthProviders;
use KnpU\OAuth2ClientBundle\Exception\InvalidStateException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Connexion par le retour d'un fournisseur OAuth (/auth/{provider}/callback). Un
 * utilisateur déjà connecté lie un compte : OAuthController s'en charge.
 */
final class OAuthAuthenticator extends AbstractAuthenticator
{
    private const string MESSAGE_ATTRIBUTE = '_oauth_message';

    public function __construct(
        private readonly OAuthProviders $providers,
        private readonly OAuthAccounts $accounts,
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function supports(Request $request): bool
    {
        return 'oauth_callback' === $request->attributes->get('_route') && !$this->security->getUser() instanceof \Symfony\Component\Security\Core\User\UserInterface;
    }

    public function authenticate(Request $request): \Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport
    {
        $provider = $request->attributes->getString('provider');
        try {
            $profile = $this->providers->fetchProfile($provider);
            [$user, $message] = $this->accounts->userFor($profile);
        } catch (InvalidStateException $exception) {
            throw new OAuthException(OAuthProviders::NAMES[$provider].' connection was cancelled or invalid. Please try again if you want to connect your account.', previous: $exception);
        } catch (\Exception $exception) {
            $this->logger->error(OAuthProviders::NAMES[$provider].' connection error', ['error' => $exception->getMessage()]);

            throw new OAuthException('An error occurred while connecting to '.OAuthProviders::NAMES[$provider].'. Please try again later.', previous: $exception);
        }

        $request->attributes->set(self::MESSAGE_ATTRIBUTE, $message);

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $message = $request->attributes->get(self::MESSAGE_ATTRIBUTE);
        if ($message instanceof TranslatableMessage) {
            $this->flash($request, 'success', $message);
        }

        return new RedirectResponse($this->urlGenerator->generate('overview'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $message = $exception instanceof OAuthException || $exception instanceof CustomUserMessageAccountStatusException
            ? $exception->getMessageKey()
            : 'Unable to sign in. User not found.';
        $this->flash($request, 'error', $message);

        return new RedirectResponse($this->urlGenerator->generate('login'));
    }

    private function flash(Request $request, string $type, string|TranslatableMessage $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
