<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use Doctrine\ORM\EntityManagerInterface;

/**
 * What a field in the logged changes of an entity type is, from its Doctrine mapping: a reference to another
 * record (its id is logged) or an embedded object (only its class name is logged, its fields separately).
 */
final readonly class AuditFieldMetadata
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * The entity type a to-one reference points to, null for other fields.
     */
    public function referenceTarget(string $class, string $field): ?string
    {
        if (!$this->isEntity($class)) {
            return null;
        }

        $metadata = $this->entityManager->getClassMetadata($class);

        return $metadata->hasAssociation($field) && $metadata->isSingleValuedAssociation($field)
            ? $metadata->getAssociationTargetClass($field)
            : null;
    }

    public function isEmbedded(string $class, string $field): bool
    {
        return (
            $this->isEntity($class)
            && array_key_exists($field, $this->entityManager->getClassMetadata($class)->embeddedClasses)
        );
    }

    private function isEntity(string $class): bool
    {
        return class_exists($class) && !$this->entityManager->getMetadataFactory()->isTransient($class);
    }
}
