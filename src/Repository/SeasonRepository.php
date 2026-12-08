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
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Service\ResetInterface;

/**
 * @extends ServiceEntityRepository<Season>
 */
final class SeasonRepository extends ServiceEntityRepository implements ResetInterface
{
    use TypedResultsTrait;

    private ?Uuid $currentId = null;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Season::class);
    }

    /**
     * The current season. Asked for several times per request (navigation, pages): the id is remembered
     * and the entity comes from the identity map afterwards.
     */
    public function findCurrent(): ?Season
    {
        if (null !== $this->currentId) {
            $season = $this->find($this->currentId);

            // Still current (unless switched in this request)
            if (true === $season?->current) {
                return $season;
            }
        }

        $season = $this->findOneBy(['current' => true]);
        $this->currentId = $season?->id;

        return $season;
    }

    public function reset(): void
    {
        $this->currentId = null;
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
