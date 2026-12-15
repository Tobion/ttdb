<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Region;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Contracts\Service\ResetInterface;

/**
 * @extends ServiceEntityRepository<Region>
 */
final class RegionRepository extends ServiceEntityRepository implements ResetInterface
{
    /** @var ?list<Region> all regions by name, see {@see findAllOrdered()} */
    private ?array $all = null;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Region::class);
    }

    /**
     * All regions by name – a handful of rows, loaded once per request.
     *
     * @return list<Region>
     */
    public function findAllOrdered(): array
    {
        $entityManager = $this->getEntityManager();

        // Reloaded after the entity manager was cleared (the cached entities are detached then).
        if (null === $this->all || [] !== $this->all && !$entityManager->contains($this->all[0])) {
            $this->all = $this->findBy([], ['name' => 'ASC']);
        }

        return $this->all;
    }

    /**
     * Whether there is more than one region: only then pages name the region of a season.
     */
    public function hasSeveral(): bool
    {
        return count($this->findAllOrdered()) > 1;
    }

    public function findOneBySlug(string $slug): ?Region
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    public function reset(): void
    {
        $this->all = null;
    }
}
