<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Entity\AuditLog;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Clock\ClockInterface;

/**
 * Records inserts, updates and deletes of {@see Auditable} entities. The log entries are persisted
 * within the same flush, i.e. in the same transaction as the change itself.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class AuditListener
{
    /** @var array<class-string, Auditable|null> */
    private array $auditable = [];

    private bool $suspended = false;

    public function __construct(
        private readonly AuditActorProvider $actorProvider,
        private readonly ClockInterface $clock,
    ) {}

    /**
     * Runs the callback without recording changes – for bulk operations that are no individual changes, like
     * the import of legacy seasons (PLAN M16).
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function withoutAudit(callable $callback): mixed
    {
        $this->suspended = true;

        try {
            return $callback();
        } finally {
            $this->suspended = false;
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->suspended) {
            return;
        }

        $entityManager = $args->getObjectManager();
        $unitOfWork = $entityManager->getUnitOfWork();
        $normalizer = new ChangeNormalizer($entityManager);
        $actorId = $this->actorProvider->currentActorId();
        $now = $this->clock->now();

        $scheduled = [
            [AuditAction::Create, $unitOfWork->getScheduledEntityInsertions()],
            [AuditAction::Update, $unitOfWork->getScheduledEntityUpdates()],
            [AuditAction::Delete, $unitOfWork->getScheduledEntityDeletions()],
        ];
        $logMetadata = $entityManager->getClassMetadata(AuditLog::class);

        foreach ($scheduled as [$action, $entities]) {
            foreach ($entities as $entity) {
                $auditable = $this->auditable($entity);

                if (null === $auditable) {
                    continue;
                }

                $changes = array_diff_key(
                    $normalizer->changes($action, $unitOfWork->getEntityChangeSet($entity)),
                    array_flip($auditable->ignoredFields),
                );

                if (AuditAction::Update === $action && [] === $changes) {
                    continue;
                }

                $log = new AuditLog(
                    $entityManager->getClassMetadata($entity::class)->getName(),
                    $normalizer->entityId($entity),
                    $action,
                    $changes,
                    $actorId,
                    $now,
                );
                $entityManager->persist($log);
                $unitOfWork->computeChangeSet($logMetadata, $log);
            }
        }
    }

    private function auditable(object $entity): ?Auditable
    {
        if (!array_key_exists($entity::class, $this->auditable)) {
            $attributes = new \ReflectionClass($entity)->getAttributes(Auditable::class);
            $this->auditable[$entity::class] = [] === $attributes ? null : $attributes[0]->newInstance();
        }

        return $this->auditable[$entity::class];
    }
}
