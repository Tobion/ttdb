<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Domain\Player\CurrentClassification;
use App\Entity\AppUser;
use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\RatingFreeze;
use App\Entity\Season;
use App\Entity\StartingRating;
use App\Repository\ClassificationRepository;
use App\Repository\SeasonRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Closes a season's Elo ratings (SPEC §2.5, §2.9) – once per season, the seasons of a region oldest first, the
 * regions independently:
 *
 * - Classifying computes the season's players' classifications for the next season of the region purely by the
 *   Elo ranges, from their rating on the season's last day (all regions' games up to then): a new history entry
 *   valid from the next season's first day, only where it changes (the TK can override it). Never for a next season
 *   in the past (warming up the ratings over the legacy seasons never changes their classifications).
 * - Freezing fixes all ratings (all regions) up to the season's last day: the replay starts there from then on.
 *   Freezes only move forward – freezing a season that ends by the latest freeze does nothing.
 */
final readonly class SeasonRatingClosing
{
    public function __construct(
        private SeasonRepository $seasons,
        private ClassificationRepository $classifications,
        private RatingRecalculator $recalculator,
        private RatingTrigger $trigger,
        private RatingReplayLoader $loader,
        private EloRangeTables $rangeTables,
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private ClockInterface $clock,
    ) {}

    /**
     * Whether closing the season may compute the next season's classifications.
     */
    public function canClassify(Season $season): bool
    {
        $next = $this->seasons->findNext($season);
        $current = $this->seasons->findCurrentOf($season->region);

        return null !== $next && (null === $current || $next->startsOn >= $current->startsOn);
    }

    /**
     * Whether freezing the season would move the freeze forward (its last day is after the latest freeze).
     */
    public function canFreeze(Season $season): bool
    {
        $latest = $this->loader->latestFreeze();

        return null === $latest || $season->endsOn > $latest['freeze']->frozenOn;
    }

    /**
     * Whether the season is the one of its region that can be closed now (the oldest not closed).
     */
    public function isClosable(Season $season): bool
    {
        return $this->seasons->findOldestUnclosedOf($season->region)?->id->equals($season->id) === true;
    }

    /**
     * Classifies the next season and/or freezes the ratings, and marks the season closed.
     *
     * @return int the number of classifications computed
     *
     * @throws RatingImpossible
     */
    public function close(Season $season, ?AppUser $by, ClosingMode $mode = ClosingMode::ClassifyAndFreeze): int
    {
        $classify = $mode->classifies();

        if ($season->areRatingsClosed()) {
            throw new RatingImpossible('closed', 'The season is already closed.');
        }

        if (!$this->isClosable($season)) {
            throw new RatingImpossible('earlier_open', 'Earlier seasons of the region must be closed first.');
        }

        $next = $this->seasons->findNext($season);

        if ($classify && null === $next) {
            throw new RatingImpossible('no_next_season', 'The next season must exist.');
        }

        if ($classify && !$this->canClassify($season)) {
            throw new RatingImpossible('past_classifications', 'The classifications of a past season are not changed.');
        }

        return $this->trigger->deferred(fn(): int => $this->entityManager->wrapInTransaction(function () use (
            $season,
            $next,
            $by,
            $classify,
            $mode,
        ): int {
            $replay = $this->recalculator->recalculate();
            $count = $classify && null !== $next ? $this->classify($season, $next, $by) : 0;

            if ($mode->freezes() && $this->canFreeze($season)) {
                $this->freeze($season, $replay->endRatings[$season->id->toRfc4122()] ?? []);
            }

            $season->closeRatings($this->clock->now());
            $this->entityManager->flush();

            return $count;
        }));
    }

    /**
     * Keeps every rated player's rating at the end of the season's last day as the starting point of the replay.
     *
     * @param array<string, float> $ratings player id => rating at the end of the season's last day
     */
    private function freeze(Season $season, array $ratings): void
    {
        $freeze = new RatingFreeze($season->endsOn, $this->clock->now());
        $this->entityManager->persist($freeze);

        foreach ($ratings as $player => $rating) {
            $this->entityManager->persist(new StartingRating($freeze, $this->player($player), (int) round($rating)));
        }
    }

    private function classify(Season $season, Season $next, ?AppUser $by): int
    {
        $now = $this->clock->now();
        $ranges = $this->rangeTables->forSeason($next);
        $count = 0;

        foreach ($this->finalRatings($season) as $id => $rating) {
            $player = $this->player($id);
            $value = $ranges->classificationOf($rating);
            $existing = CurrentClassification::effectiveOn(
                $next->startsOn,
                $this->classifications->findForPlayers([$player], $next->startsOn),
            );

            if (null !== $existing && $existing->value === $value && !$existing->provisional) {
                continue;
            }

            $this->entityManager->persist(new Classification($player, $value, false, $next->startsOn, $now, $by));
            ++$count;
        }

        return $count;
    }

    /**
     * The (rounded) rating at the end of the season's last day of the season's players – registered in it or with
     * rated games in it – from the rating history (all regions).
     *
     * @return array<string, int> player id => rating
     */
    private function finalRatings(Season $season): array
    {
        $ratings = [];

        foreach ($this->connection->fetchAllAssociative('SELECT DISTINCT ON (player_id) player_id, rating FROM rating_day
            WHERE day <= :end AND player_id IN (
                SELECT player_id FROM player_registration WHERE season_id = :season
                UNION SELECT player_id FROM rating_day WHERE season_id = :season
            )
            ORDER BY player_id, day DESC', [
            'end' => $season->endsOn->format('Y-m-d'),
            'season' => $season->id->toRfc4122(),
        ]) as $row) {
            $ratings[(string) $row['player_id']] = (int) $row['rating'];
        }

        return $ratings;
    }

    private function player(string $id): Player
    {
        // As a Uuid: a reference to a player not loaded yet gets the id as is (a string would not fit the property).
        return (
            $this->entityManager->getReference(Player::class, Uuid::fromString($id)) ?? throw new \LogicException(
                'No player.',
            )
        );
    }
}
