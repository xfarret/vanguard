<?php

declare(strict_types=1);

namespace App\Twig\Components\Tags;

use App\Entity\Tag;
use App\Manager\TagManager;
use App\Security\OwnerVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class DeleteTagButton extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public Tag $tag;

    #[LiveAction]
    public function delete(TagManager $tagManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        $this->denyAccessUnlessGranted(OwnerVoter::FORCE_DELETE, $this->tag);

        $tagManager->remove($this->tag);
        $this->addFlash('success', $translator->trans('The tag has been removed.'));

        return $this->redirectToRoute('tags.index');
    }
}
