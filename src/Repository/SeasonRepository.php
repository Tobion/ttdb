<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Club;
use App\Entity\GamePlayer;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Region;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TournamentEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * @extends ServiceEntityRepository<Season>
 */
final class SeasonRepository extends ServiceEntityRepository implements ResetInterface
{
    use TypedResultsTrait;

    /** @var ?list<Season> all seasons, newest first, see {@see findAllNewestFirst()} */
    private ?array $all = null;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Season::class);
    }

    /**
     * All seasons, newest first. Asked for on most pages (navigation, season switcher, current season): loaded
     * once per request – a handful of rows, one per year.
     *
     * @return list<Season>
     */
    public function findAllNewestFirst(): array
    {
        $entityManager = $this->getEntityManager();

        // Reloaded after the entity manager was cleared (the cached entities are detached then).
        if (null === $this->all || [] !== $this->all && !$entityManager->contains($this->all[0])) {
            // With their regions (asked for by the current seasons and the switchers): no query per region.
            $query = $this
                ->createQueryBuilder('s')
                ->addSelect('r')
                ->join('s.region', 'r')
                ->orderBy('s.startsOn', SortDirection::Descending)
                ->addOrderBy('r.name', SortDirection::Ascending)
                ->getQuery();
            $this->all = self::resultsOf($query->getResult(), Season::class);
        }

        return $this->all;
    }

    /**
     * The seasons of a region, newest first (season switchers), taken from {@see findAllNewestFirst()}.
     *
     * @return list<Season>
     */
    public function findOfRegion(Region $region): array
    {
        return array_values(array_filter(
            $this->findAllNewestFirst(),
            static fn(Season $season): bool => $season->region === $region,
        ));
    }

    /**
     * The current season of a region (SPEC §2.9: one per region), taken from {@see findAllNewestFirst()}.
     */
    public function findCurrentOf(Region $region): ?Season
    {
        foreach ($this->findAllCurrent() as $season) {
            if ($season->region === $region) {
                return $season;
            }
        }

        return null;
    }

    /**
     * The current seasons of all regions, by region name – taken from {@see findAllNewestFirst()}, so it costs no
     * query of its own.
     *
     * @return list<Season>
     */
    public function findAllCurrent(): array
    {
        $current = self::currentOf($this->findAllNewestFirst());

        if ([] === $current) {
            // Created or switched after the list was loaded (e.g. in tests or the admin): look again.
            $this->all = null;
            $current = self::currentOf($this->findAllNewestFirst());
        }

        usort($current, static fn(Season $a, Season $b): int => $a->region->name <=> $b->region->name);

        return $current;
    }

    /**
     * The only current season – null if there is none or several (several regions): used where a single season
     * is preselected (admin forms) or shown without a region (navigation of pages without a season).
     */
    public function findSoleCurrent(): ?Season
    {
        $current = $this->findAllCurrent();

        return 1 === count($current) ? $current[0] : null;
    }

    /**
     * The newest current season (else the newest season): whose Elo range table applies where no season is given
     * (Elo ranking, rating graph, Elo help page).
     */
    public function findNewestCurrent(): ?Season
    {
        $newest = null;

        foreach ($this->findAllCurrent() as $season) {
            if (!(null === $newest || $season->startsOn > $newest->startsOn)) {
                continue;
            }

            $newest = $season;
        }

        return $newest ?? $this->findAllNewestFirst()[0] ?? null;
    }

    public function reset(): void
    {
        $this->all = null;
    }

    /**
     * Seasons of the region a club may register players for at the given time, newest first.
     *
     * @return list<Season>
     */
    public function findOpenForRegistration(Region $region, \DateTimeImmutable $now): array
    {
        $seasons = $this->findBy(['region' => $region], ['startsOn' => 'DESC']);

        return array_values(array_filter($seasons, static fn(Season $season): bool => $season->isRegistrationOpen(
            $now,
        )));
    }

    /**
     * The season of the same region before the given one (by start date), e.g. to carry over last season's players.
     */
    public function findPrevious(Season $season): ?Season
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere('s.region = :region')
            ->andWhere('s.startsOn < :startsOn')
            ->setParameter('region', $season->region)
            ->setParameter('startsOn', $season->startsOn, Types::DATE_IMMUTABLE)
            ->orderBy('s.startsOn', SortDirection::Descending)
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class)[0] ?? null;
    }

    /**
     * The season of the same region after the given one (by start date).
     */
    public function findNext(Season $season): ?Season
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere('s.region = :region')
            ->andWhere('s.startsOn > :startsOn')
            ->setParameter('region', $season->region)
            ->setParameter('startsOn', $season->startsOn, Types::DATE_IMMUTABLE)
            ->orderBy('s.startsOn', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class)[0] ?? null;
    }

    /**
     * The oldest season of the region whose Elo ratings are not closed yet (the only one of the region that can be
     * closed, SPEC §2.5).
     */
    public function findOldestUnclosedOf(Region $region): ?Season
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere('s.region = :region')
            ->andWhere('s.ratingsClosedAt IS NULL')
            ->setParameter('region', $region)
            ->orderBy('s.startsOn', SortDirection::Ascending)
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class)[0] ?? null;
    }

    /**
     * @param list<Season> $seasons
     *
     * @return list<Season>
     */
    private static function currentOf(array $seasons): array
    {
        return array_values(array_filter($seasons, static fn(Season $season): bool => $season->current));
    }

    public function findOneBySlug(string $slug): ?Season
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * Seasons in which the player was registered or played, newest first.
     *
     * @return list<Season>
     */
    public function findForPlayer(Player $player): array
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere(
                'EXISTS (SELECT 1 FROM '
                . PlayerRegistration::class
                . ' r WHERE r.season = s AND r.player = :player)'
                . ' OR EXISTS (SELECT 1 FROM '
                . GamePlayer::class
                . ' gp JOIN gp.game g JOIN g.match m JOIN m.competition c'
                . ' WHERE c.season = s AND gp.player = :player)'
                . ' OR EXISTS (SELECT 1 FROM '
                . TournamentEntry::class
                . ' te JOIN te.competition tc WHERE tc.season = s AND te.player = :player)',
            )
            ->setParameter('player', $player)
            ->orderBy('s.startsOn', SortDirection::Descending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class);
    }

    /**
     * Seasons in which the club had registered players or teams, newest first.
     *
     * @return list<Season>
     */
    public function findForClub(Club $club): array
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere(
                'EXISTS (SELECT 1 FROM '
                . PlayerRegistration::class
                . ' r WHERE r.season = s AND r.club = :club)'
                . ' OR EXISTS (SELECT 1 FROM '
                . Team::class
                . ' t JOIN t.competition c WHERE c.season = s AND t.club = :club)',
            )
            ->setParameter('club', $club)
            ->orderBy('s.startsOn', SortDirection::Descending)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class);
    }
}
