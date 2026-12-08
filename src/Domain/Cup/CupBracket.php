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
 * of a first-round team (Freilos) – and the teams by seed.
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
     *     slots: list<array{match: ?TeamMatch, bye: ?Team}>,
     *     third_place: ?TeamMatch,
     * }> empty without a bracket; "third_place": the match for 3rd place (final round only, if played)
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
        $seeded = [];

        foreach ($this->seeded($category) as $team) {
            if (null === $team->seed) {
                continue;
            }

            $seeded[$team->seed] = $team;
        }

        // Seeds are 1…n from the draw (and frozen once published): the byes follow from them.
        $firstRound = BracketBuilder::firstRound(max(2, count($seeded)));
        $rounds = [];

        for ($round = 1; $round <= $total; ++$round) {
            $slots = [];

            for ($slot = 0; $slot < (1 << ($total - $round)); ++$slot) {
                $match = $bySlot[$round][$slot] ?? null;
                $bye = null === $match && 1 === $round ? $seeded[$firstRound[$slot][0] ?? 0] ?? null : null;
                $slots[] = ['match' => $match, 'bye' => $bye];
            }

            $rounds[] = [
                'number' => $round,
                'name' => self::roundName($round, $total),
                'slots' => $slots,
                // The final is slot 0 of the last round; a match for 3rd place, if any, is slot 1.
                'third_place' => $total === $round ? $bySlot[$round][1] ?? null : null,
            ];
        }

        return $rounds;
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
