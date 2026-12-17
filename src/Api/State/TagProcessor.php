<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Api\Input\TagInput;
use App\Api\Resource\TagResource;
use App\Entity\Tag;
use App\Manager\TagManager;

/**
 * @implements ProcessorInterface<TagInput|Tag, TagResource|null>
 */
final readonly class TagProcessor implements ProcessorInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private TagManager $tagManager,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?TagResource
    {
        if ($operation instanceof Delete) {
            \assert($data instanceof Tag);
            $this->tagManager->remove($data);

            return null;
        }

        \assert($data instanceof TagInput);
        $tag = $data->applyTo($data->entity() ?? new Tag()->setUser($this->lookup->user()));
        $this->tagManager->save($tag);

        return TagResource::fromEntity($tag);
    }
}
