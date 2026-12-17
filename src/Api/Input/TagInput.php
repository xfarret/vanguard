<?php

declare(strict_types=1);

namespace App\Api\Input;

use App\Entity\Tag;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Champs de création et de modification d'un tag (TagController::validateTag()).
 */
final class TagInput
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    public ?string $label = null;

    #[Assert\Length(max: 1000)]
    public ?string $description = null;

    #[Assert\Regex(pattern: '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', message: 'The colour must be a valid hex color code (e.g., #d37445 or #f60).', normalizer: 'trim')]
    public ?string $colour = null;

    private ?Tag $tag = null;

    /**
     * Valeurs actuelles du tag, que la requête PUT remplace champ par champ.
     */
    public static function fromEntity(Tag $tag): self
    {
        $input = new self();
        $input->tag = $tag;
        $input->label = $tag->getLabel();
        $input->description = $tag->getDescription();
        $input->colour = $tag->getColour();

        return $input;
    }

    public function entity(): ?Tag
    {
        return $this->tag;
    }

    public function applyTo(Tag $tag): Tag
    {
        return $tag->setLabel((string) $this->label)
            ->setDescription($this->description)
            ->setColour($this->colour);
    }
}
