<?php

declare(strict_types=1);

namespace App\Twig\Components\Scripts;

use App\Entity\BackupTask;
use App\Entity\Script;
use App\Entity\User;
use App\Form\ScriptType;
use App\Repository\BackupTaskRepository;
use App\Security\OwnerVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Création et modification d'un script, et son rattachement aux tâches (Livewire
 * Scripts\Forms\CreateForm et UpdateForm). Écarts voulus : seules les tâches de
 * l'utilisateur sont proposées (Laravel listait celles de tous les utilisateurs), et le
 * message de succès dit « ajouté » à la création (Laravel inversait les deux messages).
 */
#[AsLiveComponent]
final class ScriptForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    private const array TEMPLATES = [
        'bash' => "#!/bin/bash\n\n# Your bash script here\n\nexit 0",
        'php' => "#!/usr/bin/env php\n<?php\n\n// Your PHP code here\n\nexit(0);",
        'python' => "#!/usr/bin/env python3\n\nimport sys\n\n# Your Python code here\n\nsys.exit(0)",
        'node' => "#!/usr/bin/env node\n\n// Your Node.js code here\n\nprocess.exit(0);",
    ];

    /**
     * Le formulaire porte déjà le nom « script ».
     */
    #[LiveProp(fieldName: 'existingScript')]
    public ?Script $script = null;

    public function __construct(
        private readonly BackupTaskRepository $tasks,
    ) {
    }

    #[LiveAction]
    public function setScriptTemplate(#[LiveArg] string $template): void
    {
        if (isset(self::TEMPLATES[$template])) {
            $this->formValues['script'] = self::TEMPLATES[$template];
        }
    }

    /**
     * Scripts déjà rattachés à chaque tâche, par type, pour prévenir qu'ils seront remplacés.
     *
     * @return array<int, array<string, string>> identifiant de la tâche => type => libellé
     */
    public function getExistingAssociations(): array
    {
        $associations = [];
        foreach ($this->tasks->findBy(['user' => $this->currentUser()]) as $task) {
            foreach ($task->getScripts() as $script) {
                $associations[(int) $task->getId()][$script->getType()] ??= $script->getLabel();
            }
        }

        return $associations;
    }

    public function getSelectedType(): string
    {
        $type = $this->formValues['type'] ?? null;

        return \is_string($type) ? $type : Script::TYPE_PRESCRIPT;
    }

    #[LiveAction]
    public function submit(EntityManagerInterface $entityManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if ($this->script instanceof \App\Entity\Script) {
            $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $this->script);
        }

        $this->submitForm();
        $form = $this->getForm();
        $script = $form->getData();
        if (!$script instanceof Script) {
            throw new \LogicException('Le formulaire rend un script.');
        }

        if (!$this->script instanceof \App\Entity\Script) {
            $entityManager->persist($script->setUser($this->currentUser()));
        } else {
            foreach ($this->tasks->findWithScript($script) as $task) {
                $task->removeScript($script);
            }
        }

        $selected = $form->get('backupTasks')->getData();
        foreach (is_iterable($selected) ? $selected : [] as $task) {
            if (!$task instanceof BackupTask) {
                continue;
            }
            foreach ($task->getScripts() as $existing) {
                if ($existing->getType() === $script->getType()) {
                    $task->removeScript($existing);
                }
            }
            $task->addScript($script);
        }
        $entityManager->flush();

        $message = $this->script instanceof \App\Entity\Script ? 'The script :label has been updated.' : 'The script :label has been added.';
        $this->addFlash('success', $translator->trans($message, [':label' => $script->getLabel()]));

        return $this->redirectToRoute('scripts.index');
    }

    /**
     * @return FormInterface<Script>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(ScriptType::class, $this->script ?? (new Script())->setType(Script::TYPE_PRESCRIPT), [
            'user' => $this->currentUser(),
            'backup_tasks' => $this->script instanceof \App\Entity\Script ? $this->tasks->findWithScript($this->script) : [],
        ]);
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
