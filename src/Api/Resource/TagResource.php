<?php

declare(strict_types=1);

namespace App\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Api\ApiProblem;
use App\Api\Input\TagInput;
use App\Api\State\TagProcessor;
use App\Api\State\TagProvider;
use App\Api\ValidationErrorFormat;
use App\Entity\Tag;

#[ApiResource(
    shortName: 'Tag',
    operations: [
        new GetCollection(uriTemplate: '/tags'),
        new Get(uriTemplate: '/tags/{id}'),
        new Post(uriTemplate: '/tags', input: TagInput::class),
        new Put(uriTemplate: '/tags/{id}', input: TagInput::class),
        new Delete(uriTemplate: '/tags/{id}'),
    ],
    provider: TagProvider::class,
    processor: TagProcessor::class,
    extraProperties: [
        ApiProblem::NOT_FOUND => ['error' => 'Not Found', 'message' => 'Tag not found'],
        ValidationErrorFormat::KEY => ValidationErrorFormat::GIVEN_DATA_WITH_ERROR,
    ],
)]
final readonly class TagResource
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $label,
        public ?string $description,
        public ?string $colour,
        public ?string $createdAt,
        public ?string $updatedAt,
    ) {
    }

    public static function fromEntity(Tag $tag): self
    {
        return new self(
            (int) $tag->getId(),
            (int) $tag->getUser()->getId(),
            $tag->getLabel(),
            $tag->getDescription(),
            $tag->getColour(),
            ApiDate::iso($tag->getCreatedAt()),
            ApiDate::iso($tag->getUpdatedAt()),
        );
    }
}
