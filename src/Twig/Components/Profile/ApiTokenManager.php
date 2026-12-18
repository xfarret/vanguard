<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\PersonalAccessToken;
use App\Entity\User;
use App\Helper\RelativeTimeHelper;
use App\Security\Api\TokenAbilities;
use App\Service\ApiTokenService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\ValidatableComponentTrait;

/**
 * Jetons d'API du profil (api-token-manager de Laravel).
 */
#[AsLiveComponent]
final class ApiTokenManager extends AbstractController
{
    use DefaultActionTrait;
    use Toasts;
    use ValidatableComponentTrait;

    public const array EXPIRATION_OPTIONS = ['1_month' => '1 Month', '6_months' => '6 Months', '1_year' => '1 Year', 'never' => 'Never', 'custom' => 'Custom'];

    #[LiveProp(writable: true)]
    #[Assert\NotBlank(message: 'The name field is required.')]
    #[Assert\Length(max: 255, maxMessage: 'The name field must not be greater than 255 characters.')]
    public string $name = '';

    /**
     * @var array<string, bool>
     */
    #[LiveProp(writable: true)]
    public array $abilities = [];

    #[LiveProp(writable: true)]
    #[Assert\Choice(choices: ['1_month', '6_months', '1_year', 'never', 'custom'], message: 'The selected expiration option is invalid.')]
    public string $expirationOption = '1_month';

    #[LiveProp(writable: true)]
    public ?string $customExpirationDate = null;

    #[LiveProp]
    public ?string $plainTextToken = null;

    #[LiveProp]
    public ?int $apiTokenIdBeingDeleted = null;

    #[LiveProp]
    public ?int $viewingTokenId = null;

    /**
     * @var array<string, bool>
     */
    #[LiveProp]
    public array $expandedGroups = [];

    public function __construct(
        private readonly ApiTokenService $apiTokenService,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    public function mount(): void
    {
        $this->resetAbilities();
        $this->expandedGroups = array_fill_keys(array_keys(TokenAbilities::GROUPS), false);
    }

    /**
     * Jetons avec leur badge d'expiration et leurs abilities, calculés ici : dans les
     * composants imbriqués du template (modales, lignes), « this » désigne le composant enfant.
     *
     * @return list<array{token: PersonalAccessToken, status: string, expiration: string, abilities: list<string>}>
     */
    public function getTokens(): array
    {
        return array_map($this->describe(...), $this->apiTokenService->tokensFor($this->currentUser()));
    }

    /**
     * @return array{token: PersonalAccessToken, status: string, expiration: string, abilities: list<string>}|null
     */
    public function getTokenBeingDeleted(): ?array
    {
        return $this->describeById($this->apiTokenIdBeingDeleted);
    }

    /**
     * @return array{token: PersonalAccessToken, status: string, expiration: string, abilities: list<string>}|null
     */
    public function getViewingToken(): ?array
    {
        return $this->describeById($this->viewingTokenId);
    }

    public function hasSelectedAbilities(): bool
    {
        return [] !== array_filter($this->abilities);
    }

    #[LiveAction]
    public function createApiToken(): void
    {
        $this->validate();

        $selected = array_keys(array_filter($this->abilities));
        $expiresAt = $this->apiTokenService->expirationDate($this->expirationOption, $this->customExpirationDate);
        $this->plainTextToken = $this->apiTokenService->createToken($this->currentUser(), $this->name, $selected, $expiresAt);

        $this->dispatchBrowserEvent('close-modal', ['name' => 'create-api-token']);
        $this->dispatchBrowserEvent('open-modal', ['name' => 'api-token-value']);
        $this->toast('success', $this->translator->trans('API Token has been created.'));

        $this->name = '';
        $this->expirationOption = '1_month';
        $this->customExpirationDate = null;
        $this->resetAbilities();
        $this->resetValidation();
    }

    #[LiveAction]
    public function confirmApiTokenDeletion(#[LiveArg] int $tokenId): void
    {
        $this->apiTokenIdBeingDeleted = $tokenId;
        $this->dispatchBrowserEvent('open-modal', ['name' => 'confirm-api-token-deletion']);
    }

    #[LiveAction]
    public function deleteApiToken(): void
    {
        if (null === $this->apiTokenIdBeingDeleted) {
            return;
        }

        $this->apiTokenService->revoke($this->currentUser(), $this->apiTokenIdBeingDeleted);
        $this->apiTokenIdBeingDeleted = null;
        $this->dispatchBrowserEvent('close-modal', ['name' => 'confirm-api-token-deletion']);
        $this->toast('success', $this->translator->trans('API Token has been revoked.'));
    }

    #[LiveAction]
    public function viewTokenAbilities(#[LiveArg] int $tokenId): void
    {
        $this->viewingTokenId = $tokenId;
        $this->dispatchBrowserEvent('open-modal', ['name' => 'view-token-abilities']);
    }

    #[LiveAction]
    public function toggleGroup(#[LiveArg] string $group): void
    {
        $this->expandedGroups[$group] = !($this->expandedGroups[$group] ?? false);
    }

    #[LiveAction]
    public function selectAllAbilities(): void
    {
        $this->abilities = array_fill_keys(array_keys($this->abilities), true);
        $this->toast('info', $this->translator->trans('Selected all token abilities.'));
    }

    #[LiveAction]
    public function deselectAllAbilities(): void
    {
        $this->abilities = array_fill_keys(array_keys($this->abilities), false);
        $this->toast('info', $this->translator->trans('Deselected all token abilities.'));
    }

    #[Assert\Callback]
    public function validateAbilities(ExecutionContextInterface $context): void
    {
        if (!$this->hasSelectedAbilities()) {
            $context->buildViolation('At least one ability must be selected.')->atPath('abilities')->addViolation();
        }
    }

    /**
     * Règles de customExpirationDate dans Laravel : required_if, date, after:today et
     * before: dans cinq ans.
     */
    #[Assert\Callback]
    public function validateCustomExpirationDate(ExecutionContextInterface $context): void
    {
        if ('custom' !== $this->expirationOption && (null === $this->customExpirationDate || '' === $this->customExpirationDate)) {
            return;
        }

        $violation = null;
        $date = null === $this->customExpirationDate || '' === $this->customExpirationDate ? false : \DateTimeImmutable::createFromFormat('!Y-m-d', $this->customExpirationDate);
        $today = $this->clock->now()->setTime(0, 0);
        $limit = $today->modify('+5 years');
        if (null === $this->customExpirationDate || '' === $this->customExpirationDate) {
            $violation = 'The custom expiration date field is required when expiration option is custom.';
        } elseif (false === $date) {
            $violation = 'The custom expiration date field must be a valid date.';
        } elseif ($date <= $today) {
            $violation = 'The custom expiration date field must be a date after today.';
        } elseif ($date >= $limit) {
            $violation = 'The custom expiration date field must be a date before {{ date }}.';
        }

        if (null !== $violation) {
            $context->buildViolation($violation)->setParameter('{{ date }}', $limit->format('Y-m-d'))->atPath('customExpirationDate')->addViolation();
        }
    }

    /**
     * @return array{token: PersonalAccessToken, status: string, expiration: string, abilities: list<string>}|null
     */
    private function describeById(?int $id): ?array
    {
        $token = null === $id ? null : $this->apiTokenService->findToken($this->currentUser(), $id);

        return $token instanceof \App\Entity\PersonalAccessToken ? $this->describe($token) : null;
    }

    /**
     * @return array{token: PersonalAccessToken, status: string, expiration: string, abilities: list<string>}
     */
    private function describe(PersonalAccessToken $token): array
    {
        $expiresAt = $token->getExpiresAt();

        return [
            'token' => $token,
            'status' => $this->apiTokenService->expirationStatus($token),
            'expiration' => $expiresAt instanceof \DateTimeImmutable ? RelativeTimeHelper::shortDiff($expiresAt, $this->clock->now()) : $this->translator->trans('Never'),
            'abilities' => TokenAbilities::scopes($token->getAbilities()),
        ];
    }

    private function resetAbilities(): void
    {
        $this->abilities = array_fill_keys(TokenAbilities::ALL, false);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page des jetons d\'API demande un utilisateur connecté.');
        }

        return $user;
    }
}
