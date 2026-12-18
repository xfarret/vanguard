<?php

declare(strict_types=1);

namespace App\Twig\Components\Scripts;

use App\Entity\Script;
use App\Manager\ScriptManager;
use App\Security\OwnerVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class DeleteScriptButton extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public Script $script;

    #[LiveAction]
    public function delete(ScriptManager $scriptManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::FORCE_DELETE, $this->script);

        $scriptManager->remove($this->script);
        $this->addFlash('success', $translator->trans('The script has been removed.'));

        return $this->redirectToRoute('scripts.index');
    }
}
