<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\AnswerValues;
use App\Domain\Scoresheet\GroupSheetReading;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Form\Match\GameInputData;
use App\Form\Match\ScoresheetChecks;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Maps a {@see GroupSheetReading} onto the games of the group – never trusting it (SPEC §2.3): scores go through
 * the normal parser and are compared with the written winners and the players' written wins and sets.
 */
final class GroupScoresheetPrefill
{
    /**
     * @param list<array{int, TournamentEntry, TournamentEntry}> $order the games in the order of the sheet
     *                                                        ({@see \App\Domain\Tournament\GroupGameOrder})
     */
    public static function map(
        TournamentGroup $group,
        GroupSheetReading $reading,
        array $order,
    ): GroupScoresheetPrefillResult {
        $games = [];
        $results = [];
        $uncertain = [];

        foreach ($order as $index => [$number]) {
            $game = $reading->games[$index + 1] ?? null;

            if (null === $game) {
                // Nothing written: not played yet, or overlooked – worth a look.
                $uncertain[] = $number;

                continue;
            }

            $games[$number] = GameInputData::fromReading($game);
            $result = $games[$number]->result();
            $winner = $reading->winners[$index + 1] ?? null;

            if (null !== $result) {
                $results[$number] = $result;
            }

            if (!$game->certain || null === $result || null !== $winner && $winner !== $result->winner()) {
                $uncertain[] = $number;
            }
        }

        $warnings = self::header($group, $reading);

        // Only a complete sheet can be compared with the players' totals.
        if (count($results) === count($order)) {
            foreach ($group->byPosition() as $membership) {
                $warning = self::totals(
                    $membership->entry,
                    $reading->totals[$membership->position] ?? null,
                    $order,
                    $results,
                );

                if (null === $warning) {
                    continue;
                }

                $warnings[] = $warning;

                foreach (self::gamesOf($membership->entry, $order) as $number => $_) {
                    $uncertain[] = $number;
                }
            }
        }

        return new GroupScoresheetPrefillResult($games, array_values(array_unique($uncertain)), $warnings);
    }

    /**
     * The player's written wins and sets against the recognised games.
     *
     * @param array{wins: string, sets: string}|null $written
     * @param list<array{int, TournamentEntry, TournamentEntry}> $order
     * @param array<int, GameResult> $results all games by number
     */
    private static function totals(
        TournamentEntry $entry,
        ?array $written,
        array $order,
        array $results,
    ): ?TranslatableMessage {
        $written ??= ['wins' => '', 'sets' => ''];
        $writtenWins = ctype_digit($written['wins']) ? (int) $written['wins'] : null;
        $writtenSets = AnswerValues::pair($written['sets']);
        $wins = 0;
        $sets = [0, 0];

        foreach (self::gamesOf($entry, $order) as $number => $side) {
            $result = $results[$number];
            $own = [$result->homeSets, $result->awaySets];
            $own = Side::Home === $side ? $own : array_reverse($own);
            $wins += (int) ($side === $result->winner());
            $sets = [$sets[0] + $own[0], $sets[1] + $own[1]];
        }

        if ((null === $writtenWins || $writtenWins === $wins) && (null === $writtenSets || $writtenSets === $sets)) {
            return null;
        }

        return new TranslatableMessage('scoresheet.group.warning.totals', [
            '%player%' => $entry->player->person->fullName,
            '%written%' => implode(' / ', array_filter(
                [
                    null === $writtenWins ? '' : (string) $writtenWins,
                    null === $writtenSets ? '' : implode(':', $writtenSets),
                ],
                static fn(string $value): bool => '' !== $value,
            )),
            '%computed%' => sprintf('%d / %d:%d', $wins, $sets[0], $sets[1]),
        ]);
    }

    /**
     * @param list<array{int, TournamentEntry, TournamentEntry}> $order
     *
     * @return array<int, Side> the player's side by game number
     */
    private static function gamesOf(TournamentEntry $entry, array $order): array
    {
        $games = [];

        foreach ($order as [$number, $home, $away]) {
            $side = match (true) {
                $home->id->equals($entry->id) => Side::Home,
                $away->id->equals($entry->id) => Side::Away,
                default => null,
            };

            if (null !== $side) {
                $games[$number] = $side;
            }
        }

        return $games;
    }

    /**
     * @return list<TranslatableMessage>
     */
    private static function header(TournamentGroup $group, GroupSheetReading $reading): array
    {
        $warnings = [];

        foreach ([
            [$reading->sheet['category'], $group->category->name],
            [$reading->sheet['round'], $group->round->name],
            [$reading->sheet['group'], $group->name],
        ] as [$written, $expected]) {
            if (self::isSame($written, $expected)) {
                continue;
            }

            $warnings[] = new TranslatableMessage('scoresheet.group.warning.header', [
                '%written%' => $written,
                '%expected%' => $expected,
            ]);
        }

        $date = ScoresheetChecks::date($reading->sheet['date'], $group->scheduledAt);

        return null === $date ? $warnings : [...$warnings, $date];
    }

    /**
     * "Gruppe 1" and "Gruppe 2" differ in one character only, so no fuzzy comparison; "2" for "Gruppe 2" is fine.
     */
    private static function isSame(string $written, string $expected): bool
    {
        $words = static fn(string $name): array => array_values(array_filter(
            (array) preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($name)),
            static fn(mixed $word): bool => '' !== $word && false !== $word,
        ));
        $a = $words($written);
        $b = $words($expected);

        return [] === array_diff($a, $b) || [] === array_diff($b, $a);
    }
}
