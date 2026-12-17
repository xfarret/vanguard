<?php

declare(strict_types=1);

namespace App\Api\Input;

use App\Entity\BackupDestination;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Champs de BackupDestinationController::validateBackupDestination().
 */
final class BackupDestinationInput
{
    private const string S3_TYPES = 'this.type in ["s3", "custom_s3"]';
    private const string SFTP_TYPE = 'this.type == "sftp"';

    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $label = null;

    #[Assert\NotBlank]
    #[Assert\Choice(choices: [BackupDestination::TYPE_CUSTOM_S3, BackupDestination::TYPE_S3, BackupDestination::TYPE_LOCAL, BackupDestination::TYPE_SFTP])]
    public ?string $type = null;

    #[Assert\When(self::S3_TYPES, constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    public ?string $s3AccessKey = null;

    #[Assert\When(self::S3_TYPES, constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    public ?string $s3SecretKey = null;

    #[Assert\When(self::S3_TYPES, constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    public ?string $s3BucketName = null;

    #[Assert\When('this.type == "s3"', constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    public ?string $customS3Region = null;

    #[Assert\When('this.type == "custom_s3"', constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    public ?string $customS3Endpoint = null;

    #[Assert\When(self::S3_TYPES, constraints: [new Assert\NotNull()])]
    public ?bool $pathStyleEndpoint = null;

    #[Assert\When(self::SFTP_TYPE, constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    public ?string $sftpHost = null;

    #[Assert\Range(min: 1, max: 65535)]
    public ?int $sftpPort = null;

    #[Assert\When(self::SFTP_TYPE, constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    public ?string $sftpUsername = null;

    #[Assert\When(self::SFTP_TYPE, constraints: [new Assert\NotBlank()])]
    #[Assert\Length(max: 255)]
    #[Assert\Regex('#^/([^/\x00]+/?)*$#')]
    public ?string $sftpPath = null;

    private ?BackupDestination $destination = null;

    /**
     * Valeurs actuelles de la destination, que la requête PUT remplace champ par champ.
     */
    public static function fromEntity(BackupDestination $destination): self
    {
        $input = new self();
        $input->destination = $destination;
        $input->label = $destination->getLabel();
        $input->type = $destination->getType();
        $input->s3AccessKey = $destination->getS3AccessKey();
        $input->s3SecretKey = $destination->getS3SecretKey();
        $input->s3BucketName = $destination->getS3BucketName();
        $input->customS3Region = $destination->getCustomS3Region();
        $input->customS3Endpoint = $destination->getCustomS3Endpoint();
        $input->pathStyleEndpoint = $destination->isPathStyleEndpoint();
        $input->sftpHost = $destination->getSftpHost();
        $input->sftpPort = $destination->getSftpPort();
        $input->sftpUsername = $destination->getSftpUsername();
        $input->sftpPath = $destination->getSftpPath();

        return $input;
    }

    public function entity(): ?BackupDestination
    {
        return $this->destination;
    }

    public function applyTo(BackupDestination $destination): BackupDestination
    {
        return $destination->setLabel((string) $this->label)
            ->setType((string) $this->type)
            ->setS3AccessKey($this->s3AccessKey)
            ->setS3SecretKey($this->s3SecretKey)
            ->setS3BucketName($this->s3BucketName)
            ->setCustomS3Region($this->customS3Region)
            ->setCustomS3Endpoint($this->customS3Endpoint)
            ->setPathStyleEndpoint($this->pathStyleEndpoint ?? $destination->isPathStyleEndpoint())
            ->setSftpHost($this->sftpHost)
            ->setSftpPort($this->sftpPort)
            ->setSftpUsername($this->sftpUsername)
            ->setSftpPath($this->sftpPath);
    }
}
