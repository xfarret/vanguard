<?php

declare(strict_types=1);

namespace App\Audit;

use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Écrit le journal d'audit des entités Auditable, comme le faisait Laravel.
 *
 * - message : « BackupTask Created », « … Updated », « … Deleted » ;
 * - context : id et class, puis les colonnes (création) ou old / new (modification) ;
 * - ip_address : adresse du client, ou « console » en ligne de commande ;
 * - guard et user_id : renseignés si un utilisateur est connecté.
 *
 * Différence voulue avec Laravel : les mots de passe, les secrets chiffrés et les jetons
 * ne sont jamais journalisés (décision de l'inventaire). La ligne est insérée avec DBAL,
 * dans la transaction du flush en cours.
 */
#[AsDoctrineListener(event: Events::postPersist)]
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::preRemove)]
#[AsDoctrineListener(event: Events::postRemove)]
final class AuditLogger
{
    public const array ALWAYS_EXCLUDED = [
        'created_at',
        'updated_at',
        'password',
        'remember_token',
        'two_factor_verified_token',
        's3_access_key',
        's3_secret_key',
        's3_bucket_name',
        'custom_s3_endpoint',
        'encryption_password',
        'database_password',
        'webhook_token',
    ];

    /** @var \WeakMap<Auditable, mixed> identifiants des entités en cours de suppression */
    private \WeakMap $removedIds;

    public function __construct(
        private readonly Connection $connection,
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly ClockInterface $clock,
    ) {
        $this->removedIds = new \WeakMap();
    }

    public function postPersist(PostPersistEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof Auditable) {
            return;
        }
        $attributes = [];
        foreach ($this->columnValues($args->getObjectManager(), $entity) as $column => $value) {
            $attributes[$column] = $value;
        }
        $this->record($entity, 'Created', $this->filter($entity, $attributes));
    }

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof Auditable) {
            return;
        }
        $em = $args->getObjectManager();
        $metadata = $em->getClassMetadata($entity::class);
        $old = [];
        $new = [];
        foreach ($em->getUnitOfWork()->getEntityChangeSet($entity) as $field => $change) {
            if (!\is_array($change)) {
                continue;
            }
            [$before, $after] = $change;
            $column = $metadata->hasAssociation($field)
                ? $metadata->getSingleAssociationJoinColumnName($field)
                : $metadata->getColumnName($field);
            $old[$column] = $this->normalize($em, $before);
            $new[$column] = $this->normalize($em, $after);
        }
        $new = $this->filter($entity, $new);
        if ([] === $new) {
            return;
        }
        $this->record($entity, 'Updated', ['old' => array_intersect_key($old, $new), 'new' => $new]);
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        $entity = $args->getObject();
        if ($entity instanceof Auditable) {
            $this->removedIds[$entity] = $entity->getId();
        }
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $entity = $args->getObject();
        if (!$entity instanceof Auditable) {
            return;
        }
        $this->record($entity, 'Deleted', [], $this->removedIds[$entity] ?? $entity->getId());
        unset($this->removedIds[$entity]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function record(Auditable $entity, string $action, array $context, mixed $id = null): void
    {
        $shortName = substr(strrchr('\\'.$entity::class, '\\') ?: '', 1);
        $user = $this->security->getUser();
        $userId = null;
        if ($user instanceof \Symfony\Component\Security\Core\User\UserInterface && method_exists($user, 'getId')) {
            $userId = $user->getId();
        }
        $request = $this->requestStack->getMainRequest();

        $this->connection->insert('audit_logs', [
            'message' => $shortName.' '.$action,
            'context' => json_encode(['id' => $this->scalarId($id ?? $entity->getId()), 'class' => $entity::getAuditClass(), ...$context], \JSON_THROW_ON_ERROR),
            'ip_address' => $request instanceof \Symfony\Component\HttpFoundation\Request ? $request->getClientIp() : 'console',
            'guard' => null === $userId ? null : $this->guard(),
            'user_id' => $userId,
            'created_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Garde Laravel équivalente au pare-feu Symfony : « sanctum » pour l'API, « web » sinon.
     */
    private function guard(): string
    {
        $request = $this->requestStack->getMainRequest();
        $firewall = $request instanceof \Symfony\Component\HttpFoundation\Request ? $this->security->getFirewallConfig($request)?->getName() : null;

        return 'api' === $firewall ? 'sanctum' : 'web';
    }

    /**
     * @return iterable<string, mixed>
     */
    private function columnValues(EntityManagerInterface $em, Auditable $entity): iterable
    {
        $metadata = $em->getClassMetadata($entity::class);
        foreach ($metadata->getFieldNames() as $field) {
            yield $metadata->getColumnName($field) => $this->normalize($em, $metadata->getFieldValue($entity, $field));
        }
        foreach ($metadata->getAssociationNames() as $association) {
            if ($metadata->isSingleValuedAssociation($association)) {
                yield $metadata->getSingleAssociationJoinColumnName($association) => $this->normalize($em, $metadata->getFieldValue($entity, $association));
            }
        }
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private function filter(Auditable $entity, array $attributes): array
    {
        return array_diff_key($attributes, array_flip([...self::ALWAYS_EXCLUDED, ...$entity::getExcludedFromAuditing()]));
    }

    private function normalize(EntityManagerInterface $em, mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof \Stringable => (string) $value,
            \is_object($value) => $this->scalarId(current($em->getUnitOfWork()->getEntityIdentifier($value)) ?: null),
            default => $value,
        };
    }

    private function scalarId(mixed $id): mixed
    {
        return $id instanceof \Stringable ? (string) $id : $id;
    }
}
