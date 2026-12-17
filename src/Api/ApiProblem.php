<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Erreur de l'API avec le corps JSON que renvoyait le contrôleur Laravel : {"message": ...},
 * précédé de "error" pour certaines ressources.
 */
final class ApiProblem extends HttpException
{
    /**
     * Clé des extraProperties d'une ressource : corps du 404 quand l'identifiant ne
     * correspond à aucune ligne (le provider rend null) ou n'est pas un nombre.
     */
    public const string NOT_FOUND = 'not_found_body';

    /**
     * @param array<string, string> $body
     */
    private function __construct(int $statusCode, public readonly array $body)
    {
        parent::__construct($statusCode, $body['message']);
    }

    public static function message(int $statusCode, string $message): self
    {
        return new self($statusCode, ['message' => $message]);
    }

    public static function error(int $statusCode, string $error, string $message): self
    {
        return new self($statusCode, ['error' => $error, 'message' => $message]);
    }
}
