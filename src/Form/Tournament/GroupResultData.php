<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GroupResults;
use App\Entity\TournamentGroup;
use App\Form\Match\GameInputData;

/**
 * Result entry of a tournament group: the games by number and the players' statuses.
 */
final class GroupResultData
{
    /** @var array<int, GameInputData> by game number */
    public array $games = [];

    /** @var array<string, EntryStatus> by entry id */
    public array $statuses = [];

    /**
     * The games as they were when the form was loaded (game number => {@see GameInputData::key()}): saving
     * applies only the rows the user changed, so a save never empties a game someone else entered meanwhile.
     */
    public string $loaded = '';

    public static function forGroup(TournamentGroup $group): self
    {
        $data = new self();
        $entered = [];

        foreach ($group->games as $game) {
            $entered[$game->number] = GameInputData::fromGame($game);
        }

        foreach (GroupResults::games($group) as [$number]) {
            $data->games[$number] = $entered[$number] ?? new GameInputData();
        }

        foreach ($group->entries as $membership) {
            $data->statuses[$membership->entry->id->toRfc4122()] = $membership->status;
        }

        $data->loaded = self::encode(self::keys($data->games));

        return $data;
    }

    /**
     * One line per game – number, tab, key (JSON without tabs or line breaks) –, base64 for the hidden field.
     *
     * @param array<int, string> $keys
     */
    private static function encode(array $keys): string
    {
        return base64_encode(implode("\n", array_map(
            static fn(int $number, string $key): string => $number . "\t" . $key,
            array_keys($keys),
            $keys,
        )));
    }

    /**
     * @param array<int, GameInputData> $games
     *
     * @return array<int, string> game number => key
     */
    public static function keys(array $games): array
    {
        return array_map(static fn(GameInputData $input): string => $input->key(), $games);
    }

    /**
     * @return array<int, string>|null the loaded keys; null if missing or invalid
     */
    public function loadedKeys(): ?array
    {
        $lines = base64_decode($this->loaded, strict: true);

        if (false === $lines || '' === $lines) {
            return null;
        }

        $keys = [];

        foreach (explode("\n", $lines) as $line) {
            [$number, $key] = explode("\t", $line, limit: 2) + [1 => ''];
            $keys[(int) $number] = $key;
        }

        return $keys;
    }
}
