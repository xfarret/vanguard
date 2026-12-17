<?php

declare(strict_types=1);

namespace App\Api\Serializer;

use App\Api\Pagination\Paginator;
use App\Api\Resource\ResourceList;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Enveloppe des JsonResource de Laravel : {"data": ...} pour un élément ou une liste, et
 * les liens et la pagination de Laravel pour une page.
 */
final class ResourceEnvelopeNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    private const string WRAPPED = 'app_resource_wrapped';

    /**
     * @return array<string, mixed>
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        $context[self::WRAPPED] = true;
        $normalize = fn (object $item): mixed => $this->normalizer->normalize($item, $format, $context);

        return match (true) {
            $data instanceof Paginator => $data->toArray(array_map($normalize, $data->items)),
            $data instanceof ResourceList => ['data' => array_map($normalize, $data->items)],
            default => ['data' => $normalize($data)],
        };
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return 'json' === $format
            && !isset($context[self::WRAPPED])
            && \is_object($data)
            && ($data instanceof Paginator || str_starts_with($data::class, 'App\\Api\\Resource\\'));
    }

    public function getSupportedTypes(?string $format): array
    {
        return ['object' => false];
    }
}
