<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\DefaultTwoFactorFormRenderer;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorFormRendererInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Provider\TwoFactorProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Twig\Environment;

/**
 * Code de l'application d'authentification. Ce fournisseur remplace celui de
 * scheb/2fa-totp : il lit la table de laragear et refuse un code déjà utilisé.
 */
#[AutoconfigureTag('scheb_two_factor.provider', ['alias' => 'totp'])]
final readonly class TotpProvider implements TwoFactorProviderInterface
{
    public function __construct(
        private TwoFactorAuthentications $twoFactorAuthentications,
        private Environment $twig,
    ) {
    }

    public function beginAuthentication(AuthenticationContextInterface $context): bool
    {
        $user = $context->getUser();

        return $user instanceof User && $this->twoFactorAuthentications->isEnabled($user);
    }

    public function prepareAuthentication(object $user): void
    {
    }

    public function validateAuthenticationCode(object $user, #[\SensitiveParameter] string $authenticationCode): bool
    {
        return $user instanceof User && $this->twoFactorAuthentications->validateCode($user, $authenticationCode);
    }

    public function getFormRenderer(): TwoFactorFormRendererInterface
    {
        return new DefaultTwoFactorFormRenderer($this->twig, 'security/two_factor_challenge.html.twig');
    }
}
