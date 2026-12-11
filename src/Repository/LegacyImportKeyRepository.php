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
     * The entities of all keys starting with the prefix (e.g. "venue:").
     *
     * @return list<Uuid>
     */
    public function entityIdsWithPrefix(string $prefix): array
    {
        /** @var list<LegacyImportKey> $keys */
        $keys = $this
            ->createQueryBuilder('k')
            ->where('k.key LIKE :prefix')
            ->setParameter('prefix', addcslashes($prefix, characters: '%_') . '%')
            ->getQuery()
            ->getResult();

        return array_map(static fn(LegacyImportKey $key): Uuid => $key->entityId, $keys);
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
