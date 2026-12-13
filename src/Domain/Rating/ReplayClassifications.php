<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * The classification history during a replay (SPEC §2.5, global per SPEC §2.9): the entry in effect for a player on
 * a day and which "reset rating" entries take effect when – each resets once.
 */
final class ReplayClassifications
{
    /** @var array<string, list<ReplayClassification>> by player */
    private array $entries = [];

    /** @var array<string, true> classification ids whose reset has been applied */
    private array $applied = [];

    /**
     * @param list<ReplayClassification> $classifications
     */
    public function __construct(array $classifications)
    {
        foreach ($classifications as $entry) {
            $this->entries[$entry->player][] = $entry;
        }
    }

    public function effectiveOn(string $player, \DateTimeImmutable $day): ?ReplayClassification
    {
        return ReplayClassification::effectiveOn($day, $this->entries[$player] ?? []);
    }

    /**
     * The days resets take effect: on "valid from", between seasons on the next season's first day, at the earliest
     * on the first day replayed. An entry valid by the frozen day and set before the freeze is part of the frozen
     * ratings (counted as applied).
     *
     * @return array<string, list<string>> day => players
     */
    public function resetDays(ReplayCalendar $calendar, \DateTimeImmutable $firstDay, ?ReplayFreeze $freeze): array
    {
        $resetDays = [];

        foreach ($this->entries as $entries) {
            foreach (array_filter(
                $entries,
                static fn(ReplayClassification $entry): bool => $entry->resetsRating,
            ) as $entry) {
                if (null !== $freeze && $entry->validFrom <= $freeze->frozenOn && $entry->setAt <= $freeze->frozenAt) {
                    $this->applied[$entry->id] = true;

                    continue;
                }

                $day = $calendar->firstSeasonDayFrom(max($entry->validFrom, $firstDay));

                if (null !== $day) {
                    $resetDays[$day->format('Y-m-d')][] = $entry->player;
                }
            }
        }

        return $resetDays;
    }

    /**
     * Whether the entry resets the rating now (a reset entry not applied yet); marks it applied.
     */
    public function takeReset(?ReplayClassification $effective): bool
    {
        if (null === $effective || !$effective->resetsRating || array_key_exists($effective->id, $this->applied)) {
            return false;
        }

        $this->applied[$effective->id] = true;

        return true;
    }
}
