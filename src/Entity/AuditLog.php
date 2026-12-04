<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\AuditAction;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One recorded change of an {@see \App\Domain\Audit\Auditable} entity. Immutable; written by
 * {@see \App\Domain\Audit\AuditListener}. The actor is stored without foreign key so log entries
 * survive the deletion of the user.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Index(name: 'audit_log_entity_idx', columns: ['entity_class', 'entity_id'])]
final class AuditLog
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /**
     * @param array<string, mixed> $changes field => new value (create), [old, new] (update) or empty (delete)
     */
    public function __construct(
        #[ORM\Column(length: 100)]
        public private(set) string $entityClass,
        #[ORM\Column(type: UuidType::NAME)]
        public private(set) Uuid $entityId,
        #[ORM\Column(length: 10, enumType: AuditAction::class)]
        public private(set) AuditAction $action,
        #[ORM\Column(type: Types::JSON, options: ['jsonb' => true])]
        public private(set) array $changes,
        #[ORM\Column(type: UuidType::NAME, nullable: true)]
        public private(set) ?Uuid $actorId,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $occurredAt,
    ) {
        $this->id = Uuid::v7();
    }
}
