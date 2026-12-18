<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * Langue de l'utilisateur connecté (middleware UserLanguage de Laravel). Une langue
 * inconnue, ou l'option « interface en anglais » du profil, garde l'anglais.
 */
final readonly class UserLanguageListener
{
    /**
     * @param array<string, string> $availableLanguages
     */
    public function __construct(
        private Security $security,
        private LocaleSwitcher $localeSwitcher,
        #[Autowire(param: 'app.available_languages')]
        private array $availableLanguages,
    ) {
    }

    /**
     * Après le firewall (priorité 8), qui charge l'utilisateur. LocaleSwitcher change la
     * langue de la requête et du traducteur.
     */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 7)]
    public function __invoke(): void
    {
        $user = $this->security->getUser();
        if ($user instanceof User && isset($this->availableLanguages[$user->getInterfaceLanguage()])) {
            $this->localeSwitcher->setLocale($user->getInterfaceLanguage());
        }
    }
}
