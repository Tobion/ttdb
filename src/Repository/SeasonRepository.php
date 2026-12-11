<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Club;
use App\Entity\GamePlayer;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TournamentEntry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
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
            $this->all = $this->findBy([], ['startsOn' => 'DESC']);
        }

        return $this->all;
    }

    /**
     * The current season, taken from {@see findAllNewestFirst()} – the list is needed on most pages anyway, so
     * this costs no query of its own.
     */
    public function findCurrent(): ?Season
    {
        foreach ($this->findAllNewestFirst() as $season) {
            if ($season->current) {
                return $season;
            }
        }

        // Created or switched after the list was loaded (e.g. in tests or the admin): look again.
        $this->all = null;

        foreach ($this->findAllNewestFirst() as $season) {
            if ($season->current) {
                return $season;
            }
        }

        return null;
    }

    public function reset(): void
    {
        $this->all = null;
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

    /**
     * The season after the given one (by start date).
     */
    public function findNext(Season $season): ?Season
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere('s.startsOn > :startsOn')
            ->setParameter('startsOn', $season->startsOn, Types::DATE_IMMUTABLE)
            ->orderBy('s.startsOn', 'ASC')
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class)[0] ?? null;
    }

    /**
     * The oldest season whose Elo ratings are not frozen yet (the only one that can be closed, SPEC §2.5).
     */
    public function findOldestWithOpenRatings(): ?Season
    {
        $query = $this
            ->createQueryBuilder('s')
            ->andWhere('s.ratingsFrozenAt IS NULL')
            ->orderBy('s.startsOn', 'ASC')
            ->setMaxResults(1)
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class)[0] ?? null;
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
            ->orderBy('s.startsOn', 'DESC')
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
            ->orderBy('s.startsOn', 'DESC')
            ->getQuery();

        return self::resultsOf($query->getResult(), Season::class);
    }
}
