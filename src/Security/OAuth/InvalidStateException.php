<?php

declare(strict_types=1);

namespace App\Security\OAuth;

/**
 * Le retour du fournisseur ne porte pas l'état envoyé, ou l'utilisateur a refusé l'accès.
 */
final class InvalidStateException extends \RuntimeException
{
}
