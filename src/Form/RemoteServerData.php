<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\RemoteServer;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Données des formulaires des serveurs (Livewire CreateRemoteServerForm et
 * UpdateRemoteServerForm). À la création, l'utilisateur et le port SSH ne sont demandés
 * qu'avec le tunnel SSH ; à la modification, ils le sont toujours.
 */
#[UniqueEntity(fields: ['ipAddress'], message: 'This remote server has already been added.', entityClass: RemoteServer::class, identifierFieldNames: ['id'])]
final class RemoteServerData
{
    #[Assert\NotBlank(message: 'Please enter a label for this remote server.')]
    public string $label = '';

    #[Assert\NotBlank(message: 'Please enter the IP address of your remote server.')]
    #[Assert\Ip(version: Assert\Ip::ALL, message: 'The IP address must be a valid IP address.')]
    public string $ipAddress = '';

    public bool $useTunnelSsh = false;

    #[Assert\Range(notInRangeMessage: 'The port number you have entered is invalid.', min: 1, max: 65535)]
    public ?int $port = null;

    public ?string $username = null;

    #[Assert\Length(max: 255)]
    #[Assert\Regex(pattern: '/^[A-Za-z0-9_.@-]+$/', message: 'The database username may only contain letters, numbers, dots, dashes, underscores and @.')]
    public ?string $databaseUsername = null;

    public ?string $databasePassword = null;

    /**
     * Lu par UniqueEntity, pour qu'un serveur garde sa propre adresse IP.
     */
    public private(set) ?int $id = null;

    public static function fromEntity(RemoteServer $server): self
    {
        $data = new self();
        $data->id = $server->getId();
        $data->label = $server->getLabel();
        $data->ipAddress = $server->getIpAddress();
        $data->username = $server->getUsername();
        $data->port = (int) $server->getPort();
        $data->databaseUsername = $server->getDatabaseUsername();
        $data->useTunnelSsh = true;

        return $data;
    }

    #[Assert\Callback]
    public function validateSshAccess(ExecutionContextInterface $context): void
    {
        if (!$this->useTunnelSsh) {
            return;
        }
        if (null === $this->username || '' === $this->username) {
            $context->buildViolation('Please enter a username for this remote server.')->atPath('username')->addViolation();
        }
        if (null === $this->port) {
            $context->buildViolation('The port field is required.')->atPath('port')->addViolation();
        }
    }

    /**
     * Sans tunnel, le port garde la valeur par défaut de la colonne (22) : Laravel enregistrait
     * null, que la colonne refuse.
     */
    public function applyTo(RemoteServer $server): RemoteServer
    {
        $server->setLabel($this->label)
            ->setIpAddress($this->ipAddress)
            ->setUsername((string) $this->username)
            ->setPort((string) ($this->port ?? 22))
            ->setDatabaseUsername('' === $this->databaseUsername ? null : $this->databaseUsername);
        if (null !== $this->databasePassword && '' !== $this->databasePassword) {
            $server->setDatabasePassword($this->databasePassword);
        }

        return $server;
    }
}
