<?php

declare(strict_types=1);

namespace App\Twig\Components\NotificationStreams;

use App\Entity\NotificationStream;
use App\Entity\User;
use App\Form\NotificationStreamData;
use App\Form\NotificationStreamType;
use App\Security\OwnerVoter;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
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
 * Création et modification d'un flux de notification (Livewire CreateNotificationStream et
 * UpdateNotificationStream).
 */
#[AsLiveComponent]
final class NotificationStreamForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public ?NotificationStream $stream = null;

    public function __construct(
        #[Autowire(env: 'TELEGRAM_BOT_ID')]
        public readonly string $telegramBotId,
    ) {
    }

    public function getValueInputType(): string
    {
        $type = $this->formValues['type'] ?? null;

        return NotificationStreamData::VALUE_FIELDS[\is_string($type) ? $type : ''][1] ?? 'text';
    }

    public function getSelectedType(): string
    {
        $type = $this->formValues['type'] ?? null;

        return \is_string($type) ? $type : '';
    }

    /**
     * Erreur du script de connexion Telegram (LogsJsErrors de Laravel).
     */
    #[LiveAction]
    public function logJsError(#[LiveArg] string $message, LoggerInterface $logger): void
    {
        $logger->error('Error from js script for Telegram authentication.', ['error' => $message]);
    }

    #[LiveAction]
    public function submit(EntityManagerInterface $entityManager, ClockInterface $clock, TranslatorInterface $translator): Response
    {
        if (null !== $this->stream) {
            $this->denyAccessUnlessGranted(OwnerVoter::UPDATE, $this->stream);
        }

        $this->submitForm();
        $data = $this->getForm()->getData();
        $user = $this->getUser();
        if (!$data instanceof NotificationStreamData || !$user instanceof User) {
            throw new \LogicException('Le formulaire rend les données du flux et la page demande un utilisateur connecté.');
        }

        if (null === $this->stream) {
            $entityManager->persist($data->applyTo((new NotificationStream())->setUser($user), $clock));
        } else {
            $data->applyTo($this->stream, $clock);
        }
        $entityManager->flush();

        $this->addFlash('success', $translator->trans(null === $this->stream ? 'Notification stream has been added.' : 'Notification stream has been updated.'));

        return $this->redirectToRoute('notification-streams.index');
    }

    /**
     * @return FormInterface<NotificationStreamData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(
            NotificationStreamType::class,
            null === $this->stream ? new NotificationStreamData() : NotificationStreamData::fromEntity($this->stream),
            ['telegram' => '' !== $this->telegramBotId],
        );
    }
}
