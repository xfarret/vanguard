<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BackupDestination;
use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire du profil (profile.update-profile-information-form de Laravel).
 */
#[UniqueEntity(fields: ['email'], message: 'The email has already been taken.', entityClass: User::class, identifierFieldNames: ['id'])]
final class ProfileData
{
    public const array PAGINATION_COUNTS = [15, 30, 50, 100];

    #[Assert\NotBlank(message: 'Please enter a name.')]
    #[Assert\Length(max: 255, maxMessage: 'Your name is too long. Please try a shorter name.')]
    public string $name = '';

    #[Assert\NotBlank(message: 'Please enter an email address.')]
    #[Assert\Email(message: 'Please enter a valid email address.')]
    #[Assert\Length(max: 255)]
    #[Assert\Regex(pattern: '/\p{Lu}/u', message: 'The email field must be lowercase.', match: false)]
    public string $email = '';

    #[Assert\Email(message: 'Please enter a valid email address for Gravatar.')]
    #[Assert\Regex(pattern: '/\p{Lu}/u', message: 'The gravatar email field must be lowercase.', match: false)]
    public ?string $gravatarEmail = null;

    #[Assert\NotBlank(message: 'Please specify a timezone.')]
    public string $timezone = '';

    #[Assert\NotBlank(message: 'Please specify a language for your account.')]
    public string $language = '';

    public bool $languageForInterface = true;

    public ?BackupDestination $preferredBackupDestination = null;

    public int $paginationCount = 15;

    public bool $receivingWeeklySummaryEmail = false;

    /**
     * Lu par UniqueEntity, pour que l'utilisateur garde sa propre adresse.
     */
    public private(set) ?int $id = null;

    public static function fromUser(User $user): self
    {
        $data = new self();
        $data->id = $user->getId();
        $data->name = $user->getName();
        $data->email = $user->getEmail();
        $data->gravatarEmail = $user->getGravatarEmail();
        $data->timezone = $user->getTimezone();
        $data->language = $user->getLanguage();
        $data->languageForInterface = $user->usesLanguageForInterface();
        $data->preferredBackupDestination = $user->getPreferredBackupDestination();
        $data->paginationCount = $user->getPaginationCount();
        $data->receivingWeeklySummaryEmail = $user->isOptedInForWeeklySummary();

        return $data;
    }
}
