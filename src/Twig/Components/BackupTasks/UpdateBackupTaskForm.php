<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Form\BackupTaskData;
use App\Form\BackupTaskType;
use App\Repository\TaggableRepository;
use App\Security\OwnerVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class UpdateBackupTaskForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;
    use SavesBackupTask;

    #[LiveProp]
    public BackupTask $task;

    public function __construct(
        private readonly TaggableRepository $taggables,
    ) {
    }

    #[LiveAction]
    public function submit(EntityManagerInterface $entityManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $this->task);

        $this->submitForm();
        $data = $this->getForm()->getData();
        if (!$data instanceof BackupTaskData) {
            throw new \LogicException('Le formulaire rend les données de la tâche.');
        }
        $this->save($this->task, $data, $entityManager, $this->taggables);

        $this->addFlash('success', $translator->trans('Backup task details saved.'));

        return $this->redirectToRoute('backup-tasks.index');
    }

    /**
     * @return FormInterface<BackupTaskData>
     */
    protected function instantiateForm(): FormInterface
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('La page demande un utilisateur connecté.');
        }

        return $this->createForm(BackupTaskType::class, BackupTaskData::fromEntity($this->task, $user->getTimezone(), $this->taggables->tagsOf($this->task)), [
            'user' => $user,
            'editing' => true,
            'validation_groups' => BackupTaskData::STEPS,
        ]);
    }
}
