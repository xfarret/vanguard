<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\Attributes\After;

/**
 * Change une variable d'environnement le temps d'un test, puis remet sa valeur d'origine.
 * Un unset() ne suffit pas : .env n'est lu qu'une fois, et les tests suivants perdraient
 * la variable (la CLI Symfony masque ce défaut, car elle exporte aussi les variables).
 */
trait EnvironmentOverrideTrait
{
    /** @var array<string, array{server: ?string, env: ?string}> */
    private array $originalEnvironment = [];

    protected function overrideEnv(string $name, string $value): void
    {
        $this->originalEnvironment[$name] ??= ['server' => $_SERVER[$name] ?? null, 'env' => $_ENV[$name] ?? null];
        $_SERVER[$name] = $_ENV[$name] = $value;
    }

    #[After]
    protected function restoreEnv(): void
    {
        foreach ($this->originalEnvironment as $name => $original) {
            if (null === $original['server']) {
                unset($_SERVER[$name]);
            } else {
                $_SERVER[$name] = $original['server'];
            }
            if (null === $original['env']) {
                unset($_ENV[$name]);
            } else {
                $_ENV[$name] = $original['env'];
            }
        }
        $this->originalEnvironment = [];
    }
}
