<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use Doctrine\DBAL\Connection;

/**
 * Recalculates the Elo ratings (SPEC §2.5, §2.9): replays all regions' games after the latest freeze from its frozen
 * ratings and writes the changed history rows – in one transaction with the open season rows locked, so concurrent
 * recalculations run one after the other and each reads all results committed before it.
 */
final readonly class RatingRecalculator
{
    public function __construct(
        private Connection $connection,
        private RatingReplayLoader $loader,
        private RatingDayWriter $writer,
    ) {}

    /**
     * @return RatingReplay the replay after the latest freeze (empty without open seasons)
     */
    public function recalculate(): RatingReplay
    {
        return $this->connection->transactional(function (): RatingReplay {
            $latest = $this->loader->latestFreeze();
            $freeze = $latest['freeze'] ?? null;
            $seasons = $this->loader->lockOpenSeasons($freeze);
            $replay = RatingReplay::run(
                $this->loader->startingRatings($latest['id'] ?? null),
                $this->loader->replaySeasons($seasons, $freeze),
                [] === $seasons ? [] : $this->loader->classifications(),
                $freeze,
            );

            if ([] !== $seasons) {
                $this->writer->write($freeze?->frozenOn, $replay->days);
            }

            return $replay;
        });
    }
}
