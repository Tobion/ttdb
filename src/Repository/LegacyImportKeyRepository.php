<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\LegacyImportKey;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<LegacyImportKey>
 */
final class LegacyImportKeyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LegacyImportKey::class);
    }

    public function entityId(string $key): ?Uuid
    {
        return $this->findOneBy(['key' => $key])?->entityId;
    }

    /**
     * Records (or moves) the key to the entity; the caller flushes.
     */
    public function remember(string $key, Uuid $entityId): void
    {
        $existing = $this->findOneBy(['key' => $key]);

        if (null !== $existing) {
            $existing->pointTo($entityId);

            return;
        }

        $this->getEntityManager()->persist(new LegacyImportKey($key, $entityId));
    }
}
