<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use Doctrine\DBAL\Connection;

/**
 * Recalculates the Elo ratings (SPEC §2.5): replays all open seasons (ratings not frozen) from the frozen
 * starting ratings of the first one and writes the changed history rows – in one transaction with the open
 * season rows locked, so concurrent recalculations run one after the other and each reads all results
 * committed before it.
 */
final readonly class RatingRecalculator
{
    public function __construct(
        private Connection $connection,
        private RatingReplayLoader $loader,
        private RatingDayWriter $writer,
    ) {}

    /**
     * @return RatingReplay the replay of the open seasons (empty without open seasons)
     */
    public function recalculate(): RatingReplay
    {
        return $this->connection->transactional(function (): RatingReplay {
            $seasons = $this->loader->lockOpenSeasons();
            $replay = RatingReplay::run(
                $this->loader->startingRatings(array_key_first($seasons)),
                $this->loader->replaySeasons($seasons),
            );
            $this->writer->write(array_keys($seasons), $replay->days);

            return $replay;
        });
    }
}
