<?php

declare(strict_types=1);

namespace App\Twig\Components\Profile;

use App\Entity\User;
use App\Form\ProfileData;
use App\Form\ProfileType;
use App\Service\UserService;
use App\Twig\Components\Toasts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Informations du profil (profile.update-profile-information-form de Laravel).
 */
#[AsLiveComponent]
final class ProfileForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;
    use Toasts;

    public function __construct(
        private readonly UserService $userService,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return array{monday: string, friday: string}
     */
    public function getWeeklySummaryPeriod(): array
    {
        return $this->userService->weeklySummaryPeriod($this->currentUser());
    }

    #[LiveAction]
    public function save(): void
    {
        $this->submitForm();
        $data = $this->getForm()->getData();
        if (!$data instanceof ProfileData) {
            throw new \LogicException('Le formulaire du profil rend un ProfileData.');
        }

        $this->userService->updateProfile($this->currentUser(), $data);
        $this->toast('success', $this->translator->trans('Profile details saved.'));
    }

    /**
     * @return FormInterface<ProfileData>
     */
    protected function instantiateForm(): FormInterface
    {
        $user = $this->currentUser();

        return $this->createForm(ProfileType::class, ProfileData::fromUser($user), ['user' => $user]);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page du profil demande un utilisateur connecté.');
        }

        return $user;
    }
}
