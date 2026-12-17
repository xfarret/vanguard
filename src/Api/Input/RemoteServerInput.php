<?php

declare(strict_types=1);

namespace App\Api\Input;

use App\Entity\RemoteServer;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Champs de RemoteServerController::validateRemoteServer(). L'adresse IP est unique pour
 * toute l'instance, comme la règle unique:remote_servers de Laravel.
 */
#[UniqueEntity(fields: ['ipAddress'], message: 'The ip address has already been taken.', entityClass: RemoteServer::class, identifierFieldNames: ['id'])]
final class RemoteServerInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $label = null;

    #[Assert\NotBlank]
    #[Assert\Ip(version: Assert\Ip::ALL)]
    public ?string $ipAddress = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $username = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 65535)]
    public ?int $port = null;

    #[Assert\Length(max: 255)]
    #[Assert\Regex('/^[A-Za-z0-9_.@-]+$/')]
    public ?string $databaseUsername = null;

    /**
     * Gardé tel quel quand il n'est pas envoyé.
     */
    #[Assert\Length(max: 255)]
    public ?string $databasePassword = null;

    /**
     * Lu par UniqueEntity, pour qu'un serveur garde sa propre adresse IP.
     */
    public private(set) ?int $id = null;

    private ?RemoteServer $server = null;

    /**
     * Valeurs actuelles du serveur, que la requête PUT remplace champ par champ.
     */
    public static function fromEntity(RemoteServer $server): self
    {
        $input = new self();
        $input->server = $server;
        $input->id = $server->getId();
        $input->label = $server->getLabel();
        $input->ipAddress = $server->getIpAddress();
        $input->username = $server->getUsername();
        $input->port = (int) $server->getPort();
        $input->databaseUsername = $server->getDatabaseUsername();

        return $input;
    }

    public function entity(): ?RemoteServer
    {
        return $this->server;
    }

    public function applyTo(RemoteServer $server): RemoteServer
    {
        $server->setLabel((string) $this->label)
            ->setIpAddress((string) $this->ipAddress)
            ->setUsername((string) $this->username)
            ->setPort((string) $this->port)
            ->setDatabaseUsername($this->databaseUsername);
        if (null !== $this->databasePassword) {
            $server->setDatabasePassword($this->databasePassword);
        }

        return $server;
    }
}
