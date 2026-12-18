<?php

declare(strict_types=1);

namespace App\Security\Api;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Symfony\Component\Security\Http\Authorization\OAuth2ScopeVoter;

/**
 * Refus d'access_control quand le jeton n'a pas l'ability demandée, avec le message de
 * CustomMissingAbilityException.
 */
final class ApiAccessDeniedHandler implements AccessDeniedHandlerInterface
{
    public function handle(Request $request, AccessDeniedException $accessDeniedException): \Symfony\Component\HttpFoundation\JsonResponse
    {
        $abilities = [];
        foreach ($accessDeniedException->getAttributes() as $attribute) {
            if (\is_string($attribute)) {
                $abilities = [...$abilities, ...OAuth2ScopeVoter::getRequiredScopes($attribute) ?? []];
            }
        }
        $message = [] === $abilities
            ? $accessDeniedException->getMessage()
            : 'Access denied due to insufficient permissions. Required token ability scopes: '.implode(', ', $abilities);

        return new JsonResponse(['message' => $message], Response::HTTP_FORBIDDEN);
    }
}
