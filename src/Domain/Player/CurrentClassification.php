<?php

declare(strict_types=1);

namespace App\Domain\Player;

use App\Entity\Classification;
use App\Entity\Player;
use App\Entity\Season;
use App\Repository\ClassificationRepository;
use Psr\Clock\ClockInterface;

/**
 * Determines which classification applies (SPEC §2.5): the newest decision that is already valid. Classifications
 * are global (SPEC §2.9); a season only gives the reference day: within the season today, for a season that has not
 * started yet its first day, for a past season its last day (the final classification).
 */
final readonly class CurrentClassification
{
    public function __construct(
        private ClassificationRepository $classifications,
        private ClockInterface $clock,
    ) {}

    public function of(Player $player, Season $season): ?Classification
    {
        return $this->classifications->findEffective($player, $season->clampDate($this->clock->now()));
    }

    /**
     * {@see of()} for many players in one query; on the given day (e.g. the day they play) instead of today.
     *
     * @param list<Player> $players
     *
     * @return array<string, Classification> by player id (players without classification left out)
     */
    public function ofPlayers(array $players, Season $season, ?\DateTimeImmutable $on = null): array
    {
        $day = $season->clampDate($on ?? $this->clock->now());

        return self::effectiveByPlayer($this->classifications->findForPlayers($players, $day), $day);
    }

    /**
     * {@see of()} for all players registered in the season in one query (lists over many players).
     *
     * @return array<string, Classification> by player id (players without classification left out)
     */
    public function ofSeason(Season $season): array
    {
        $day = $season->clampDate($this->clock->now());

        return self::effectiveByPlayer($this->classifications->findForPlayersOfSeason($season, $day), $day);
    }

    /**
     * The classification in effect today for each of the given players.
     *
     * @param list<Player> $players
     *
     * @return array<string, Classification> by player id (players without classification left out)
     */
    public function today(array $players): array
    {
        $day = $this->clock->now();

        return self::effectiveByPlayer($this->classifications->findForPlayers($players, $day), $day);
    }

    /**
     * The classification in effect on the day for each player of the given classifications.
     *
     * @param array<Classification> $classifications
     *
     * @return array<string, Classification> by player id (players without one in effect left out)
     */
    public static function effectiveByPlayer(array $classifications, \DateTimeImmutable $day): array
    {
        $byPlayer = [];

        foreach ($classifications as $classification) {
            $byPlayer[$classification->player->id->toRfc4122()][] = $classification;
        }

        $result = [];

        foreach ($byPlayer as $id => $ofPlayer) {
            $effective = self::effectiveOn($day, $ofPlayer);

            if (null !== $effective) {
                $result[$id] = $effective;
            }
        }

        return $result;
    }

    /**
     * The classification in effect on the day among the given ones (of one player): the newest decision
     * among those already valid – the rule of {@see ClassificationRepository::findEffective()} in PHP.
     *
     * @param list<Classification> $classifications
     */
    public static function effectiveOn(\DateTimeImmutable $day, array $classifications): ?Classification
    {
        $day = $day->setTime(hour: 0, minute: 0);
        $valid = array_filter(
            $classifications,
            static fn(Classification $classification): bool => $classification->validFrom <= $day,
        );
        usort(
            $valid,
            static fn(Classification $a, Classification $b): int => (
                [$b->setAt, $b->id->toRfc4122()] <=> [$a->setAt, $a->id->toRfc4122()]
            ),
        );

        return $valid[0] ?? null;
    }
}
