<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Symfony\Component\Uid\Uuid;

/**
 * Converts Doctrine change sets into JSON-friendly audit log data. Related entities are stored by id,
 * enums by value, dates as ISO-8601 strings.
 */
final readonly class ChangeNormalizer
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * To-many collections are not recorded; the owning side of each relation is audited instead.
     *
     * @param array<string, array{mixed, mixed}|PersistentCollection<array-key, mixed>> $changeSet field => [old, new]
     *
     * @return array<string, mixed> field => new value (create), field => [old, new] (update), empty (delete)
     */
    public function changes(AuditAction $action, array $changeSet): array
    {
        $changeSet = array_filter($changeSet, is_array(...));

        return match ($action) {
            AuditAction::Create => array_map(
                fn(array $change): mixed => $this->normalize($change[1]),
                array_diff_key($changeSet, ['id' => true]),
            ),
            AuditAction::Update => array_map(fn(array $change): array => [
                $this->normalize($change[0]),
                $this->normalize($change[1]),
            ], $changeSet),
            AuditAction::Delete => [],
        };
    }

    public function entityId(object $entity): Uuid
    {
        $metadata = $this->entityManager->getClassMetadata($entity::class);
        $identifier = $metadata->getIdentifierValues($entity);

        if (!array_key_exists('id', $identifier) || !$identifier['id'] instanceof Uuid) {
            throw new \LogicException(sprintf('Auditable entity %s must have a UUID "id".', $metadata->getName()));
        }

        return $identifier['id'];
    }

    public function normalize(mixed $value): mixed
    {
        return match (true) {
            null === $value, is_scalar($value) => $value,
            $value instanceof \BackedEnum => $value->value,
            $value instanceof Uuid => $value->toRfc4122(),
            $value instanceof \DateTimeInterface => $value->format(\DateTimeInterface::ATOM),
            is_object($value) && !$this->entityManager->getMetadataFactory()->isTransient($value::class)
                => $this->entityId($value)->toRfc4122(),
            default => get_debug_type($value),
        };
    }
}
