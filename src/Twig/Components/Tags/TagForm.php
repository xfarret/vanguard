<?php

declare(strict_types=1);

namespace App\Twig\Components\Tags;

use App\Entity\Tag;
use App\Entity\User;
use App\Form\TagType;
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

/**
 * Création et modification d'un tag (Livewire Tags\CreateForm et Tags\UpdateForm).
 */
#[AsLiveComponent]
final class TagForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    /**
     * Le formulaire porte déjà le nom « tag ».
     */
    #[LiveProp(fieldName: 'existingTag')]
    public ?Tag $tag = null;

    #[LiveAction]
    public function submit(EntityManagerInterface $entityManager, TranslatorInterface $translator): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        if ($this->tag instanceof \App\Entity\Tag) {
            $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $this->tag);
        }

        $this->submitForm();
        $tag = $this->getForm()->getData();
        $user = $this->getUser();
        if (!$tag instanceof Tag || !$user instanceof User) {
            throw new \LogicException('Le formulaire rend un tag et la page demande un utilisateur connecté.');
        }

        if (!$this->tag instanceof \App\Entity\Tag) {
            $entityManager->persist($tag->setUser($user));
        }
        $entityManager->flush();

        $message = $this->tag instanceof \App\Entity\Tag ? 'The tag :label has been updated.' : 'The tag :label has been added.';
        $this->addFlash('success', $translator->trans($message, [':label' => $tag->getLabel()]));

        return $this->redirectToRoute('tags.index');
    }

    /**
     * @return FormInterface<Tag>|FormInterface<Tag|null>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(TagType::class, $this->tag);
    }
}
