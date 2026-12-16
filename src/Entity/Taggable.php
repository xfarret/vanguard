<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TaggableRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Lien polymorphe entre une étiquette et un objet étiqueté (table Laravel « taggables »).
 *
 * taggable_type contient le nom de classe du modèle Laravel (« App\Models\BackupTask »),
 * pour rester lisible par l'application Laravel en cas de retour arrière. Seules les
 * tâches de sauvegarde sont étiquetées.
 */
#[ORM\Entity(repositoryClass: TaggableRepository::class)]
#[ORM\Table(name: 'taggables')]
#[ORM\Index(name: 'taggables_taggable_type_taggable_id_index', columns: ['taggable_type', 'taggable_id'])]
class Taggable
{
    public const string TYPE_BACKUP_TASK = 'App\Models\BackupTask';

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Tag::class)]
    #[ORM\JoinColumn(name: 'tag_id', onDelete: 'CASCADE')]
    private Tag $tag;

    #[ORM\Id]
    #[ORM\Column(name: 'taggable_type', type: Types::STRING, length: 255)]
    private string $taggableType;

    #[ORM\Id]
    #[ORM\Column(name: 'taggable_id', type: Types::BIGINT)]
    private int $taggableId;

    public function __construct(Tag $tag, string $taggableType, int $taggableId)
    {
        $this->tag = $tag;
        $this->taggableType = $taggableType;
        $this->taggableId = $taggableId;
    }

    public static function forBackupTask(Tag $tag, BackupTask $backupTask): self
    {
        return new self($tag, self::TYPE_BACKUP_TASK, (int) $backupTask->getId());
    }

    public function getTag(): Tag
    {
        return $this->tag;
    }

    public function getTaggableType(): string
    {
        return $this->taggableType;
    }

    public function getTaggableId(): int
    {
        return $this->taggableId;
    }
}
