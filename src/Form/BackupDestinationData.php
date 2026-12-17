<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BackupDestination;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données des formulaires des destinations (Livewire CreateBackupDestinationForm,
 * UpdateBackupDestinationForm et HasSftpFields). Les règles diffèrent de celles de l'API :
 * l'interface accepte DigitalOcean Spaces et a ses propres messages.
 */
final class BackupDestinationData
{
    public const array TYPES = [
        'Amazon S3' => BackupDestination::TYPE_S3,
        'Custom S3' => BackupDestination::TYPE_CUSTOM_S3,
        'DigitalOcean S3 Spaces' => BackupDestination::TYPE_DO_SPACES,
        'Local' => BackupDestination::TYPE_LOCAL,
        'SFTP (another server)' => BackupDestination::TYPE_SFTP,
    ];

    private const string S3_TYPES = 'this.type in ["custom_s3", "s3", "digitalocean_spaces"]';
    private const string SFTP_TYPE = 'this.type == "sftp"';

    #[Assert\NotBlank(message: 'Please enter a label.')]
    public string $label = '';

    #[Assert\NotBlank(message: 'Please select a type.')]
    public ?string $type = BackupDestination::TYPE_CUSTOM_S3;

    #[Assert\When(self::S3_TYPES, constraints: [new Assert\NotBlank(message: 'Please enter a valid S3 access key.')])]
    public ?string $s3AccessKey = null;

    #[Assert\When(self::S3_TYPES, constraints: [new Assert\NotBlank(message: 'Please enter a valid S3 secret key.')])]
    public ?string $s3SecretKey = null;

    #[Assert\When(self::S3_TYPES, constraints: [new Assert\NotBlank(message: 'Please enter a valid S3 bucket name.')])]
    public ?string $s3BucketName = null;

    #[Assert\When('this.type == "s3"', constraints: [new Assert\NotBlank(message: 'Please enter a valid S3 region.')])]
    public ?string $customS3Region = null;

    #[Assert\When('this.type in ["custom_s3", "digitalocean_spaces"]', constraints: [new Assert\NotBlank(message: 'Please enter a valid S3 endpoint URL.')])]
    public ?string $customS3Endpoint = null;

    public bool $usePathStyleEndpoint = true;

    #[Assert\When(self::SFTP_TYPE, constraints: [new Assert\NotBlank(message: 'Please enter the host of the SFTP server.'), new Assert\Length(max: 255)])]
    public ?string $sftpHost = null;

    #[Assert\When(self::SFTP_TYPE, constraints: [new Assert\NotBlank(message: 'Please enter the SSH port of the SFTP server.')])]
    #[Assert\Range(notInRangeMessage: 'The SSH port must be a number between 1 and 65535.', min: 1, max: 65535)]
    public ?int $sftpPort = 22;

    #[Assert\When(self::SFTP_TYPE, constraints: [new Assert\NotBlank(message: 'Please enter the SSH username.'), new Assert\Length(max: 255)])]
    public ?string $sftpUsername = null;

    #[Assert\When(self::SFTP_TYPE, constraints: [
        new Assert\NotBlank(message: 'Please enter the base directory on the SFTP server.'),
        new Assert\Length(max: 255),
        new Assert\Regex(pattern: '#^/([^/\x00]+/?)*$#', message: 'The base directory must be an absolute Unix path.'),
    ])]
    public ?string $sftpPath = null;

    public static function fromEntity(BackupDestination $destination): self
    {
        $data = new self();
        $data->label = $destination->getLabel();
        $data->type = $destination->getType();
        $data->s3AccessKey = $destination->getS3AccessKey();
        $data->s3SecretKey = $destination->getS3SecretKey();
        $data->s3BucketName = $destination->getS3BucketName();
        $data->customS3Region = $destination->getCustomS3Region();
        $data->customS3Endpoint = $destination->getCustomS3Endpoint();
        $data->usePathStyleEndpoint = $destination->isPathStyleEndpoint();
        $data->sftpHost = $destination->getSftpHost();
        $data->sftpPort = $destination->getSftpPort() ?? 22;
        $data->sftpUsername = $destination->getSftpUsername();
        $data->sftpPath = $destination->getSftpPath();

        return $data;
    }

    /**
     * Les champs SFTP ne sont gardés que pour une destination SFTP (sftpAttributes()).
     */
    public function applyTo(BackupDestination $destination): BackupDestination
    {
        $sftp = BackupDestination::TYPE_SFTP === $this->type;

        return $destination->setLabel($this->label)
            ->setType((string) $this->type)
            ->setS3AccessKey($this->s3AccessKey)
            ->setS3SecretKey($this->s3SecretKey)
            ->setS3BucketName($this->s3BucketName)
            ->setCustomS3Region($this->customS3Region)
            ->setCustomS3Endpoint($this->customS3Endpoint)
            ->setPathStyleEndpoint($this->usePathStyleEndpoint)
            ->setSftpHost($sftp ? trim((string) $this->sftpHost) : null)
            ->setSftpPort($sftp ? $this->sftpPort : null)
            ->setSftpUsername($sftp ? trim((string) $this->sftpUsername) : null)
            ->setSftpPath($sftp ? trim((string) $this->sftpPath) : null);
    }
}
