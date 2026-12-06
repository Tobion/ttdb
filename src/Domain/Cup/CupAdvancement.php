<?php

declare(strict_types=1);

namespace App\Domain\Cup;

use App\Entity\Category;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;

/**
 * Moves cup winners into the next round's match (SPEC §2.4). The weaker seed (higher seed number) plays
 * at home. A changed result (TK correction, forfeit, removed result) replaces the team it put there –
 * as long as that next match has no result yet. The caller flushes.
 */
final readonly class CupAdvancement
{
    public function __construct(
        private TeamMatchRepository $matches,
    ) {}

    /**
     * @return bool false if the next match already has a result and was left unchanged (the TK fixes it)
     */
    public function afterResultChange(TeamMatch $match): bool
    {
        if (null === $match->category || null === $match->cupRound || null === $match->bracketSlot) {
            return true;
        }

        return $this->place($match->category, $match->cupRound, $match->bracketSlot, self::winner($match), [
            $match->homeTeam,
            $match->awayTeam,
        ]);
    }

    /**
     * Puts the winner of a slot (or a team with a bye) into the next round's match.
     *
     * @param list<Team|null> $previous teams that may have been put there earlier from this slot
     *
     * @return bool false if the next match already has a result and was left unchanged
     */
    public function place(Category $category, int $round, int $slot, ?Team $winner, array $previous): bool
    {
        [$nextSlot] = BracketBuilder::nextSlot($slot);
        $next = $this->matches->findOneBy([
            'category' => $category,
            'cupRound' => $round + 1,
            'bracketSlot' => $nextSlot,
        ]);

        if (!$next instanceof TeamMatch) {
            return true;
        }

        $previousIds = array_map(static fn(Team $team): string => $team->id->toRfc4122(), array_filter($previous));
        $teams = [];

        foreach ([$next->homeTeam, $next->awayTeam] as $team) {
            if (!(null !== $team && !in_array($team->id->toRfc4122(), $previousIds, strict: true))) {
                continue;
            }

            $teams[] = $team;
        }

        if (null !== $winner) {
            $teams[] = $winner;
        }

        if (self::ids($teams) === self::ids([$next->homeTeam, $next->awayTeam])) {
            return true;
        }

        if ($next->hasResult()) {
            return false;
        }

        [$home, $away] = self::homeFirst($teams);
        $next->pairCupTeams($home, $away);

        return true;
    }

    /**
     * The weaker seed (higher seed number; unseeded counts as weakest) plays at home.
     *
     * @param list<Team> $teams one or two teams
     *
     * @return array{?Team, ?Team}
     */
    public static function homeFirst(array $teams): array
    {
        usort($teams, static fn(Team $a, Team $b): int => ($b->seed ?? PHP_INT_MAX) <=> ($a->seed ?? PHP_INT_MAX));

        return [$teams[0] ?? null, $teams[1] ?? null];
    }

    public static function winner(TeamMatch $match): ?Team
    {
        $home = $match->homeGames ?? 0;
        $away = $match->awayGames ?? 0;

        if (!$match->hasResult() || $home === $away) {
            return null;
        }

        return $home > $away ? $match->homeTeam : $match->awayTeam;
    }

    /**
     * @param list<Team|null> $teams
     *
     * @return list<string>
     */
    private static function ids(array $teams): array
    {
        $ids = array_map(static fn(Team $team): string => $team->id->toRfc4122(), array_filter($teams));
        sort($ids);

        return $ids;
    }
}
