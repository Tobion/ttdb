<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Tournament\EntryStatus;
use App\Entity\TournamentGroup;

/**
 * Which rows of a tournament group's result form the user changed since loading it (SPEC §2.3: several people
 * entering at once never empty each other's games), and the games entered after applying them.
 */
final class GroupResultChanges
{
    /**
     * @param array<int, string> $current the stored games' keys
     *
     * @return array{list<int>, list<int>} the rows the user changed, and those also changed by someone else
     */
    public static function changes(array $current, GroupResultData $data): array
    {
        $loaded = $data->loadedKeys() ?? $current;
        $changed = [];
        $conflicts = [];

        foreach (GroupResultData::keys($data->games) as $number => $key) {
            $was = $loaded[$number] ?? $current[$number] ?? '';
            $now = $current[$number] ?? '';

            // Untouched, or someone else entered the same meanwhile: nothing to do.
            if ($key === $was || $key === $now) {
                continue;
            }

            if ($now !== $was) {
                $conflicts[] = $number;

                continue;
            }

            $changed[] = $number;
        }

        return [$changed, $conflicts];
    }

    /**
     * @param array<int, string> $current the stored games' keys
     * @param array<int, ?GameResult> $results changes (null: emptied)
     *
     * @return list<int> the entered game numbers after the changes
     */
    public static function enteredAfter(array $current, array $results): array
    {
        $entered = [];

        foreach ($current as $number => $key) {
            $isEntered = array_key_exists($number, $results) ? null !== $results[$number] : '' !== $key;

            if ($isEntered) {
                $entered[] = $number;
            }
        }

        return $entered;
    }

    /**
     * @return array<string, EntryStatus> unchanged statuses (only the TK changes them)
     */
    public static function statuses(TournamentGroup $group): array
    {
        $statuses = [];

        foreach ($group->entries as $membership) {
            $statuses[$membership->entry->id->toRfc4122()] = $membership->status;
        }

        return $statuses;
    }
}
