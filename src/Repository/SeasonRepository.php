<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Season;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Season>
 */
final class SeasonRepository extends ServiceEntityRepository
{
    use TypedResultsTrait;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Season::class);
    }

    public function findCurrent(): ?Season
    {
        return $this->findOneBy(['current' => true]);
    }

    /**
     * Seasons a club may register players for at the given time, newest first.
     *
     * @return list<Season>
     */
    public function findOpenForRegistration(\DateTimeImmutable $now): array
    {
        $seasons = $this->findBy([], ['startsOn' => 'DESC']);

        return array_values(array_filter($seasons, static fn(Season $season): bool => $season->isRegistrationOpen(
            $now,
        )));
    }

    /**
     * The season before the given one (by start date), e.g. to carry over last season's players.
     */
    public function findPrevious(Season $season): ?Season
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere('s.startsOn < :startsOn')
            ->setParameter('startsOn', $season->startsOn, Types::DATE_IMMUTABLE)
            ->orderBy('s.startsOn', 'DESC')
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class)[0] ?? null;
    }

    public function findOneBySlug(string $slug): ?Season
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
