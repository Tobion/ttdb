<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Domain\Match\GameStatus;
use App\Domain\Match\Side;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Game;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Repository\TournamentGroupRepository;
use App\Repository\TournamentRoundRepository;

/**
 * Tables of the tournament groups and the cumulative ranking per category (SPEC §2.3) from the stored
 * games – only published groups whose games are all entered count.
 */
final class TournamentScoring
{
    /** @var array<string, list<TournamentRound>> rounds per tournament (asked for every group) */
    private array $roundsOf = [];

    public function __construct(
        private readonly TournamentRoundRepository $rounds,
        private readonly TournamentGroupRepository $groups,
    ) {}

    /**
     * @return list<TournamentRound> by number
     */
    public function rounds(Competition $tournament): array
    {
        return $this->roundsOf[$tournament->id->toRfc4122()] ??= $this->rounds->findBy(['competition' => $tournament], [
            'number' => 'ASC',
        ]);
    }

    public function isFinal(TournamentRound $round): bool
    {
        $rule = $round->competition->tournamentRule ?? TournamentRule::SffsRanking;

        return $rule->isFinal($round->number, count($this->rounds($round->competition)));
    }

    /**
     * @return list<GroupStanding>
     */
    public function groupTable(TournamentGroup $group): array
    {
        $entries = [];

        foreach ($group->entries as $membership) {
            $entries[$membership->entry->id->toRfc4122()] = $membership->status;
        }

        if ($this->isFinal($group->round)) {
            return GroupRanking::rankFinal($entries, self::games($group));
        }

        return GroupRanking::rank(
            $group->round->competition->tournamentRule ?? TournamentRule::SffsRanking,
            $entries,
            self::games($group),
        );
    }

    /**
     * The category's ranking over the published groups of the regular rounds.
     *
     * @param ?list<TournamentGroup> $groups the category's groups if already loaded (with their games)
     *
     * @return list<CumulativeStanding>
     */
    public function standings(Competition $tournament, Category $category, ?array $groups = null): array
    {
        $groups ??= $this->groups->findByCategoryWithResults($category);
        $tables = [];

        foreach ($this->rounds($tournament) as $round) {
            if ($this->isFinal($round)) {
                continue;
            }

            foreach (array_filter(
                $groups,
                static fn(TournamentGroup $group): bool => $group->round === $round,
            ) as $group) {
                // Points count once all games of the group are entered.
                if (!$group->isPublished() || !self::isComplete($group)) {
                    continue;
                }

                $tables[$round->number] = [...($tables[$round->number] ?? []), ...$this->groupTable($group)];
            }
        }

        return TournamentStandings::rank($tables);
    }

    /**
     * All games between players who played the round are entered (annulled players' games don't matter).
     */
    public static function isComplete(TournamentGroup $group): bool
    {
        return [] === self::missing($group);
    }

    /**
     * The games between players who count that are not entered – of the group as stored, or with the given
     * game numbers entered (e.g. before saving a change).
     *
     * @param list<int>|null $entered
     *
     * @return list<int> game numbers
     */
    public static function missing(TournamentGroup $group, ?array $entered = null): array
    {
        $entered ??= array_map(static fn(Game $game): int => $game->number, $group->games->toArray());
        $missing = [];

        foreach (GroupResults::games($group) as [$number, $home, $away]) {
            $counts =
                true === $group->membership($home)?->status->counts()
                && true === $group->membership($away)?->status->counts();

            if ($counts && !in_array($number, $entered, strict: true)) {
                $missing[] = $number;
            }
        }

        return $missing;
    }

    /**
     * The group's games as seen by the ranking (entries instead of players; walkovers count as won 3:0
     * without balls, games not played are left out).
     *
     * @return list<GroupGame>
     */
    public static function games(TournamentGroup $group): array
    {
        $entryOfPlayer = [];

        foreach ($group->entries as $membership) {
            $entryOfPlayer[$membership->entry->player->id->toRfc4122()] = $membership->entry->id->toRfc4122();
        }

        $games = [];

        foreach ($group->games as $game) {
            $home = self::entryOf($game, Side::Home, $entryOfPlayer);
            $away = self::entryOf($game, Side::Away, $entryOfPlayer);

            if (null === $home || null === $away || GameStatus::NotPlayed === $game->status) {
                continue;
            }

            $homeBalls = 0;
            $awayBalls = 0;

            foreach ($game->sets as $set) {
                $homeBalls += $set->homePoints;
                $awayBalls += $set->awayPoints;
            }

            $games[] = new GroupGame($home, $away, $game->homeSets, $game->awaySets, $homeBalls, $awayBalls);
        }

        return $games;
    }

    /**
     * @param array<string, string> $entryOfPlayer
     */
    private static function entryOf(Game $game, Side $side, array $entryOfPlayer): ?string
    {
        foreach ($game->players as $gamePlayer) {
            if ($gamePlayer->side === $side && null !== $gamePlayer->player) {
                return $entryOfPlayer[$gamePlayer->player->id->toRfc4122()] ?? null;
            }
        }

        return null;
    }
}
