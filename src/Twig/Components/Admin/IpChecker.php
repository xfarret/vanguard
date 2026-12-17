<?php

declare(strict_types=1);

namespace App\Twig\Components\Admin;

use App\Entity\User;
use App\Manager\UserManager;
use App\Security\AdminVoter;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PreReRender;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\ValidatableComponentTrait;

/**
 * Vérificateur d'IP (Admin/IPChecker/IPCheckerPage) : utilisateurs inscrits ou connectés
 * pour la dernière fois depuis une adresse IPv4.
 */
#[AsLiveComponent]
final class IpChecker
{
    use DefaultActionTrait;
    use ValidatableComponentTrait;

    private const array SEARCH_TYPES = ['both', 'registration', 'login'];

    #[LiveProp(writable: true)]
    #[Assert\NotBlank(message: 'Please enter an IP address to analyze.')]
    #[Assert\Ip(version: Assert\Ip::V4)]
    public ?string $ipAddress = null;

    #[LiveProp]
    public string $searchType = 'both';

    /**
     * Adresse et type de la dernière recherche : les résultats ne changent qu'à la
     * recherche suivante.
     */
    #[LiveProp]
    public ?string $checkedIp = null;

    #[LiveProp]
    public string $checkedType = 'both';

    public function __construct(
        private readonly Security $security,
        private readonly UserManager $userManager,
    ) {
    }

    /**
     * Une adresse donnée dans l'URL lance la recherche.
     */
    public function mount(?string $ipAddress = null): void
    {
        $this->ipAddress = $ipAddress;
        if (null !== $ipAddress && '' !== $ipAddress) {
            $this->check();
        }
    }

    #[PreReRender]
    public function denyNonAdministrators(): void
    {
        if (!$this->security->isGranted(AdminVoter::ROLE)) {
            throw new NotFoundHttpException();
        }
    }

    public function isChecked(): bool
    {
        return null !== $this->checkedIp;
    }

    /**
     * @return list<User>
     */
    public function getResults(): array
    {
        if (null === $this->checkedIp) {
            return [];
        }

        return $this->userManager->findByIp($this->checkedIp, match ($this->checkedType) {
            'registration' => 'registration',
            'login' => 'login',
            default => 'both',
        });
    }

    #[LiveAction]
    public function check(): void
    {
        $this->denyNonAdministrators();
        $this->validate();
        $this->checkedIp = $this->ipAddress;
        $this->checkedType = $this->searchType;
    }

    #[LiveAction]
    public function updateSearchType(#[LiveArg] string $type): void
    {
        $this->denyNonAdministrators();
        if (\in_array($type, self::SEARCH_TYPES, true)) {
            $this->searchType = $type;
        }
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->denyNonAdministrators();
        $this->ipAddress = null;
        $this->searchType = 'both';
        $this->checkedIp = null;
        $this->checkedType = 'both';
        $this->clearValidation();
    }
}
