<?php

declare(strict_types=1);

namespace App\Twig\Components\BackupTasks;

use App\Entity\BackupTask;
use App\Entity\User;
use App\Form\BackupTaskData;
use App\Form\BackupTaskType;
use App\Security\OwnerVoter;
use App\Service\BackupTaskService;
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

    #[LiveProp]
    public BackupTask $task;

    public function __construct(
        private readonly BackupTaskService $backupTaskService,
    ) {
    }

    #[LiveAction]
    public function submit(TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $this->task);

        $this->submitForm();
        $data = $this->getForm()->getData();
        if (!$data instanceof BackupTaskData) {
            throw new \LogicException('Le formulaire rend les données de la tâche.');
        }
        $this->backupTaskService->update($this->task, $data);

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

        return $this->createForm(BackupTaskType::class, $this->backupTaskService->taskData($this->task, $user), [
            'user' => $user,
            'editing' => true,
            'validation_groups' => BackupTaskData::STEPS,
        ]);
    }
}
