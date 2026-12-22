<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Entity\Player;
use App\Entity\RatingFreeze;
use App\Entity\StartingRating;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Replays the Elo ratings from the earliest season and freezes them again on the latest freeze's day (SPEC §2.9) –
 * after a change to frozen seasons that must count, like merging duplicate players. The ratings of closed seasons
 * can change (also those of the merged players' opponents); the classifications already computed from them stay.
 */
final readonly class RatingRebuild
{
    public function __construct(
        private RatingRecalculator $recalculator,
        private RatingReplayLoader $loader,
        private EntityManagerInterface $entityManager,
        private Connection $connection,
        private ClockInterface $clock,
    ) {}

    public function rebuild(): void
    {
        $this->entityManager->wrapInTransaction(function (): void {
            $latest = $this->loader->latestFreeze();
            // Starting ratings go with their freeze (ON DELETE CASCADE).
            $this->connection->executeStatement('DELETE FROM rating_freeze');
            $replay = $this->recalculator->recalculate();

            if (null === $latest) {
                return;
            }

            $frozenOn = $latest['freeze']->frozenOn;
            $season = $this->connection->fetchOne('SELECT id FROM season WHERE ends_on = ? LIMIT 1', [
                $frozenOn->format('Y-m-d'),
            ]);
            $ratings = false === $season ? null : $replay->endRatings[(string) $season] ?? null;

            if (null === $ratings) {
                throw new \LogicException(sprintf('No season ends on the freeze day %s.', $frozenOn->format('Y-m-d')));
            }

            $freeze = new RatingFreeze($frozenOn, $this->clock->now());
            $this->entityManager->persist($freeze);

            foreach ($ratings as $player => $rating) {
                $reference = $this->entityManager->getReference(Player::class, Uuid::fromString($player));
                \assert($reference instanceof Player, description: 'reference to a player');
                $this->entityManager->persist(new StartingRating($freeze, $reference, (int) round($rating)));
            }

            $this->entityManager->flush();
            // From the (rounded) frozen ratings, as every later recalculation does.
            $this->recalculator->recalculate();
        });
    }
}
