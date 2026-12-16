<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Match\Side;
use App\Domain\Scoresheet\AnswerValues;
use App\Domain\Scoresheet\GroupSheetReading;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Form\Match\ScoresheetChecks;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Plausibility checks of a group sheet reading (SPEC §2.3): the written winners, the players' written wins and
 * sets and the sheet's header against the recognised games and the group.
 */
final class GroupScoresheetChecks
{
    /**
     * @param list<array{int, TournamentEntry, TournamentEntry}> $order
     * @param array<int, GameResult> $results all games by number
     *
     * @return array{warnings: list<TranslatableMessage>, doubts: array<int, list<TranslatableMessage>>} doubts by
     *                                                                                        game number
     */
    public static function totals(
        TournamentGroup $group,
        GroupSheetReading $reading,
        array $order,
        array $results,
    ): array {
        $warnings = [];
        $doubts = [];

        foreach ($group->byPosition() as $membership) {
            $warning = self::playerTotals(
                $membership->entry,
                $reading->totals[$membership->position] ?? null,
                $order,
                $results,
            );

            if (null === $warning) {
                continue;
            }

            $warnings[] = $warning;

            foreach (array_keys(self::gamesOf($membership->entry, $order)) as $number) {
                $doubts[$number][] = new TranslatableMessage('scoresheet.group.doubt.totals', [
                    '%player%' => $membership->entry->player->person->fullName,
                ]);
            }
        }

        return ['warnings' => $warnings, 'doubts' => $doubts];
    }

    /**
     * The written winner is only additional information: a doubt if it contradicts the result or is neither player.
     *
     * @param Side|null $written null: somebody is written who could not be identified
     * @param GameResult|null $result null: no valid result to compare with
     */
    public static function winner(
        ?Side $written,
        ?GameResult $result,
        TournamentEntry $home,
        TournamentEntry $away,
    ): ?TranslatableMessage {
        if (null === $written) {
            return new TranslatableMessage('scoresheet.group.doubt.unknown_winner');
        }

        return (
            null === $result || $written === $result->winner()
                ? null
                : new TranslatableMessage('scoresheet.group.doubt.winner', [
                    '%player%' => (Side::Home === $written ? $home : $away)->player->person->fullName,
                ])
        );
    }

    /**
     * The player's written wins and sets against the recognised games.
     *
     * @param array{wins: string, sets: string}|null $written
     * @param list<array{int, TournamentEntry, TournamentEntry}> $order
     * @param array<int, GameResult> $results all games by number
     */
    private static function playerTotals(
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
    public static function header(TournamentGroup $group, GroupSheetReading $reading): array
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
