<?php

declare(strict_types=1);

namespace App\Domain\Cup;

use App\Entity\Category;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use App\Repository\TeamRepository;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * The bracket of a cup category for display (SPEC §2.4): rounds with their slots – a match, or a bye
 * of a first-round team (Freilos) – and the teams by seed. Slot i of a round is fed by slots 2i and 2i+1 of the
 * round before; a match's teams not decided yet are described by where they come from (BracketOrigin).
 */
final readonly class CupBracket
{
    public function __construct(
        private TeamMatchRepository $matches,
        private TeamRepository $teams,
    ) {}

    /**
     * @return list<array{
     *     number: int,
     *     name: TranslatableMessage,
     *     play_by: ?\DateTimeImmutable,
     *     slots: list<array{match: ?TeamMatch, bye: ?Team, from: list<BracketOrigin>}>,
     *     third_place: ?array{match: TeamMatch, from: list<BracketOrigin>},
     * }> empty without a bracket; "from": the earlier matches whose team is not in the match yet (top one first);
     *    "third_place": the match for 3rd place (final round only, if played)
     */
    public function rounds(Category $category): array
    {
        $bySlot = [];

        foreach ($this->matches->findBracket($category) as $match) {
            $bySlot[(int) $match->cupRound][(int) $match->bracketSlot] = $match;
        }

        if ([] === $bySlot) {
            return [];
        }

        $total = max(array_keys($bySlot));
        $byes = $this->byes($category);
        $rounds = [];

        for ($round = 1; $round <= $total; ++$round) {
            $previous = $rounds[$round - 2] ?? null;
            $slots = self::slots($bySlot[$round] ?? [], 1 << ($total - $round), $previous, $byes);

            // The final is slot 0 of the last round; a match for 3rd place, if any, is slot 1 (the semi-final losers).
            $thirdPlace = $total === $round ? $bySlot[$round][1] ?? null : null;
            $rounds[] = [
                'number' => $round,
                'name' => self::roundName($round, $total),
                'play_by' => $category->roundDeadline($round),
                'slots' => $slots,
                'third_place' => null !== $thirdPlace
                    ? ['match' => $thirdPlace, 'from' => self::losersFrom($thirdPlace, $previous)]
                    : null,
            ];
        }

        return $rounds;
    }

    /**
     * The slots of a round: its match, or (first round) the team with a bye, and where the teams not decided yet
     * come from.
     *
     * @param array<int, TeamMatch> $matches by slot
     * @param ?array{name: TranslatableMessage, slots: list<array{match: ?TeamMatch, bye: ?Team, from: list<BracketOrigin>}>, ...} $previous
     *        the round before, null for the first round
     * @param array<int, Team> $byes by first-round slot
     *
     * @return list<array{match: ?TeamMatch, bye: ?Team, from: list<BracketOrigin>}>
     */
    private static function slots(array $matches, int $count, ?array $previous, array $byes): array
    {
        $slots = [];

        for ($slot = 0; $slot < $count; ++$slot) {
            $match = $matches[$slot] ?? null;
            $bye = null === $match && null === $previous ? $byes[$slot] ?? null : null;
            $slots[] = ['match' => $match, 'bye' => $bye, 'from' => self::winnersFrom($match, $previous, $slot)];
        }

        return $slots;
    }

    /**
     * The upper seed of each first-round slot – the team with a bye where the slot has no match: seeds are 1…n from
     * the draw (and frozen once published), the byes follow from them.
     *
     * @return array<int, Team>
     */
    private function byes(Category $category): array
    {
        $seeded = [];

        foreach ($this->seeded($category) as $team) {
            if (null === $team->seed) {
                continue;
            }

            $seeded[$team->seed] = $team;
        }

        $byes = [];

        foreach (BracketBuilder::firstRound(max(2, count($seeded))) as $slot => $pairing) {
            $team = $seeded[$pairing[0]] ?? null;

            if (null !== $team) {
                $byes[$slot] = $team;
            }
        }

        return $byes;
    }

    /**
     * Teams of the category by seed (unseeded last), withdrawn ones included.
     *
     * @return list<Team>
     */
    public function seeded(Category $category): array
    {
        $teams = $this->teams->findByCategoryWithPlayers($category);
        usort(
            $teams,
            static fn(Team $a, Team $b): int => (
                [$a->seed ?? PHP_INT_MAX, $a->name] <=> [$b->seed ?? PHP_INT_MAX, $b->name]
            ),
        );

        return $teams;
    }

    /**
     * The earlier matches (slots 2i and 2i+1 of the round before) whose winner (or team with a bye) is not in the
     * match yet.
     *
     * @param ?array{name: TranslatableMessage, slots: list<array{match: ?TeamMatch, bye: ?Team, from: list<BracketOrigin>}>, ...} $previous
     *
     * @return list<BracketOrigin>
     */
    private static function winnersFrom(?TeamMatch $match, ?array $previous, int $slot): array
    {
        if (null === $match || null === $previous) {
            return [];
        }

        return self::origins(
            $match,
            $previous,
            $slot,
            'cup.winner_of',
            static fn(array $earlier): ?Team => (
                $earlier['bye'] ?? (null !== $earlier['match'] ? CupAdvancement::winner($earlier['match']) : null)
            ),
        );
    }

    /**
     * The semi-finals whose loser is not in the match for 3rd place yet.
     *
     * @param ?array{name: TranslatableMessage, slots: list<array{match: ?TeamMatch, bye: ?Team, from: list<BracketOrigin>}>, ...} $previous
     *
     * @return list<BracketOrigin>
     */
    private static function losersFrom(TeamMatch $thirdPlace, ?array $previous): array
    {
        if (null === $previous) {
            return [];
        }

        return self::origins($thirdPlace, $previous, 0, 'cup.loser_of', static function (array $earlier): ?Team {
            $semiFinal = $earlier['match'];
            $winner = null !== $semiFinal ? CupAdvancement::winner($semiFinal) : null;

            if (null === $winner) {
                return null;
            }

            return $winner === $semiFinal?->homeTeam ? $semiFinal->awayTeam : $semiFinal?->homeTeam;
        });
    }

    /**
     * @param array{name: TranslatableMessage, slots: list<array{match: ?TeamMatch, bye: ?Team, from: list<BracketOrigin>}>, ...} $previous
     * @param \Closure(array{match: ?TeamMatch, bye: ?Team, from: list<BracketOrigin>}): ?Team $advancing the team an
     *        earlier slot sends to the match, null while not decided
     *
     * @return list<BracketOrigin>
     */
    private static function origins(
        TeamMatch $match,
        array $previous,
        int $slot,
        string $label,
        \Closure $advancing,
    ): array {
        $placed = array_map(static fn(Team $team): string => $team->id->toRfc4122(), array_filter([
            $match->homeTeam,
            $match->awayTeam,
        ]));
        $origins = [];

        foreach ([2 * $slot, (2 * $slot) + 1] as $earlierSlot) {
            $earlier = $previous['slots'][$earlierSlot] ?? ['match' => null, 'bye' => null, 'from' => []];
            $team = $advancing($earlier);

            if (null !== $team && in_array($team->id->toRfc4122(), $placed, strict: true)) {
                continue;
            }

            $home = $earlier['match']?->homeTeam;
            $away = $earlier['match']?->awayTeam;
            $origins[] = new BracketOrigin(
                t($label, ['%round%' => $previous['name']]),
                $earlierSlot + 1,
                null !== $home && null !== $away ? [$home, $away] : [],
            );
        }

        return $origins;
    }

    /**
     * "Final", "Halbfinal", "Viertelfinal", "Achtelfinal", else "2. Runde".
     */
    public static function roundName(int $round, int $total): TranslatableMessage
    {
        return match ($total - $round) {
            0 => t('cup.round_final'),
            1 => t('cup.round_semi_final'),
            2 => t('cup.round_quarter_final'),
            3 => t('cup.round_eighth_final'),
            default => t('cup.round_numbered', ['%round%' => $round]),
        };
    }
}
