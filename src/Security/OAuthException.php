<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Échec du retour d'un fournisseur OAuth, avec le message de Laravel.
 */
final class OAuthException extends AuthenticationException
{
    public function getMessageKey(): string
    {
        return $this->getMessage();
    }
}
