<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Domain\Player\CurrentClassification;
use App\Entity\AppUser;
use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\StartingRating;
use App\Repository\ClassificationRepository;
use App\Repository\SeasonRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Closes a season's Elo ratings (SPEC §2.5): replays the open seasons once more, freezes every player's final
 * rating as their starting rating of the next season and – unless only freezing – classifies the season's
 * players for the next season purely by the Elo ranges (a new history entry valid from its first day; the TK
 * can override it).
 *
 * Seasons are closed oldest first. Classifications are only computed for a next season that is not in the
 * past (the current one or later): closing old seasons, e.g. after warming up the ratings over the legacy
 * seasons, never changes their classifications.
 */
final readonly class SeasonRatingClosing
{
    public function __construct(
        private SeasonRepository $seasons,
        private ClassificationRepository $classifications,
        private RatingRecalculator $recalculator,
        private RatingTrigger $trigger,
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
     * Freezes the ratings and computes the next season's classifications.
     *
     * @return int the number of classifications computed
     *
     * @throws RatingImpossible
     */
    public function close(Season $season, ?AppUser $by): int
    {
        $next = $this->nextOfClosable($season);

        if (!$this->canClassify($season)) {
            throw new RatingImpossible('past_classifications', 'The classifications of a past season are not changed.');
        }

        return $this->trigger->deferred(fn(): int => $this->entityManager->wrapInTransaction(function () use (
            $season,
            $next,
            $by,
        ): int {
            $count = $this->classify($season, $next, $this->freezeRatings($season, $next), $by);
            $this->entityManager->flush();

            return $count;
        }));
    }

    /**
     * Only freezes the ratings, no classifications (e.g. the legacy seasons after warming up the ratings).
     *
     * @throws RatingImpossible
     */
    public function freeze(Season $season): void
    {
        $next = $this->nextOfClosable($season);

        $this->trigger->deferred(fn() => $this->entityManager->wrapInTransaction(function () use (
            $season,
            $next,
        ): void {
            $this->freezeRatings($season, $next);
            $this->entityManager->flush();
        }));
    }

    /**
     * @throws RatingImpossible
     */
    private function nextOfClosable(Season $season): Season
    {
        if ($season->areRatingsFrozen()) {
            throw new RatingImpossible('closed', 'The season is already closed.');
        }

        if ($this->seasons->findOldestWithOpenRatings()?->id->equals($season->id) !== true) {
            throw new RatingImpossible('earlier_open', 'Earlier seasons must be closed first.');
        }

        return (
            $this->seasons->findNext($season) ?? throw new RatingImpossible(
                'no_next_season',
                'The next season must exist.',
            )
        );
    }

    /**
     * Replays once more and stores the final ratings as the next season's starting ratings.
     *
     * @return array<string, float> player id => final rating
     */
    private function freezeRatings(Season $season, Season $next): array
    {
        $final = $this->recalculator->recalculate()->endRatings[$season->id->toRfc4122()] ?? [];
        $this->connection->executeStatement('DELETE FROM starting_rating WHERE season_id = ?', [
            $next->id->toRfc4122(),
        ]);

        foreach ($final as $player => $rating) {
            $this->entityManager->persist(new StartingRating($next, $this->player($player), (int) round($rating)));
        }

        $season->freezeRatings($this->clock->now());

        return $final;
    }

    /**
     * @param array<string, float> $final player id => final rating
     */
    private function classify(Season $season, Season $next, array $final, ?AppUser $by): int
    {
        $now = $this->clock->now();
        $ranges = $this->rangeTables->forSeason($next);
        $active = $this->connection->fetchFirstColumn(
            'SELECT player_id FROM classification WHERE season_id = :season
            UNION SELECT player_id FROM rating_day WHERE season_id = :season',
            ['season' => $season->id->toRfc4122()],
        );
        $count = 0;

        foreach (array_map(strval(...), $active) as $id) {
            if (!array_key_exists($id, $final)) {
                continue;
            }

            $player = $this->player($id);
            $value = $ranges->classificationOf((int) round($final[$id]));
            $existing = CurrentClassification::effectiveOn($next->startsOn, $this->classifications->findBy([
                'player' => $player,
                'season' => $next,
            ]));

            if (null !== $existing && $existing->value === $value && !$existing->provisional) {
                continue;
            }

            $this->entityManager->persist(
                new Classification($player, $next, $value, false, $next->startsOn, $now, $by),
            );
            ++$count;
        }

        return $count;
    }

    private function player(string $id): Player
    {
        return $this->entityManager->getReference(Player::class, $id) ?? throw new \LogicException('No player.');
    }
}
