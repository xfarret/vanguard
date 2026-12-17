<?php

declare(strict_types=1);

namespace App\Security\Api;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessToken\AccessTokenExtractorInterface;

/**
 * Jeton de l'en-tête « Authorization: Bearer », lu comme Request::bearerToken() de Laravel.
 * L'extracteur de Symfony suit la syntaxe de la RFC 6750, qui refuse le « | » des jetons
 * de Sanctum (« id|secret »).
 */
final class SanctumTokenExtractor implements AccessTokenExtractorInterface
{
    public function extractAccessToken(Request $request): ?string
    {
        $header = (string) $request->headers->get('Authorization', '');
        $position = strrpos($header, 'Bearer ');
        if (false === $position) {
            return null;
        }
        $token = substr($header, $position + 7);
        $comma = strpos($token, ',');
        $token = false !== $comma ? substr($token, 0, $comma) : $token;

        return '' !== $token ? $token : null;
    }
}
