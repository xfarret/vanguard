<?php

declare(strict_types=1);

namespace App\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProviderInterface;
use App\Api\ApiProblem;
use App\Api\Input\TagInput;
use App\Api\Pagination\Paginator;
use App\Api\Resource\TagResource;
use App\Entity\Tag;
use App\Repository\TagRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * @implements ProviderInterface<object>
 */
final readonly class TagProvider implements ProviderInterface
{
    public function __construct(
        private ResourceLookup $lookup,
        private TagRepository $tags,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?object
    {
        if ($operation instanceof CollectionOperationInterface) {
            $query = $this->tags->createQueryBuilder('t')
                ->andWhere('t.user = :user')
                ->setParameter('user', $this->lookup->user())
                ->orderBy('t.id');
            \assert($context['request'] instanceof Request);

            return Paginator::fromQuery($query, $context['request'], TagResource::fromEntity(...));
        }

        $tag = $this->lookup->find(Tag::class, $uriVariables['id'] ?? null);
        if (null === $tag) {
            return null;
        }
        [$attribute, $verb] = ResourceLookup::permission($operation);
        $this->lookup->denyUnlessGranted($attribute, $tag, ApiProblem::error(Response::HTTP_FORBIDDEN, 'Forbidden', "You are not authorized to {$verb} this tag"));

        return match (true) {
            $operation instanceof Put => TagInput::fromEntity($tag),
            $operation instanceof Delete => $tag,
            default => TagResource::fromEntity($tag),
        };
    }
}
