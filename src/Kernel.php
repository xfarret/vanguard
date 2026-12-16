<?php

declare(strict_types=1);

namespace App;

use App\Doctrine\Type\EncryptedStringType;
use App\Security\Encryption\LaravelEncrypter;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        parent::boot();

        // DBAL instancie les types lui-même : le chiffreur leur est fourni ici.
        $container = $this->getContainer();
        EncryptedStringType::setEncrypterFactory(static fn (): LaravelEncrypter => $container->get(LaravelEncrypter::class));
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
