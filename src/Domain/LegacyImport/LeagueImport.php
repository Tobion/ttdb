<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Competition\CompetitionType;
use App\Domain\Match\Forfeit;
use App\Domain\Match\MatchFormat;
use App\Domain\Team\TeamCreator;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\MatchGroup;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The championship of a legacy season (PLAN M16): categories with their group (Spielgruppen), teams with
 * captain, venue and regular players (Mannschaften, Spielerstatus) and the matches (MMMatches) with lineup
 * and games rebuilt from the stored games ({@see LineupReconstructor}).
 *
 * Bern (SPEC §2.9): the seniors' category S (age category, Spielgruppen.SgAKat) runs alongside the others with
 * the same team numbers – a competition of its own.
 *
 * Older seasons: a category regrouped in the middle of the season (2009/10: C1/C2, then C/D with the same
 * teams) gets its second phase as a competition of its own; teams with more than 3 regular players (up to 9
 * in 2006/07) keep the 3 who played most; a team playing in another club's hall gets no venue of its own,
 * the hall still is the match venue and gives the start time.
 */
final readonly class LeagueImport
{
    public function __construct(
        private TeamCreator $teamCreator,
        private EntityManagerInterface $entityManager,
    ) {}

    private const int REGULAR_PLAYERS = 3;

    /** The "phase" of the seniors' groups: their own competition. */
    private const int SENIORS = 0;

    public function import(SeasonImport $import): void
    {
        $phaseOf = self::withoutEmptyGroups($import, self::phases($import));
        $competitions = [];

        foreach (array_unique([1, ...array_values($phaseOf)]) as $phase) {
            $competitions[$phase] = new Competition(
                $import->season,
                CompetitionType::League,
                match ($phase) {
                    self::SENIORS => 'Seniorenmeisterschaft',
                    1 => 'Mannschaftsmeisterschaft',
                    default => sprintf('Mannschaftsmeisterschaft – %d. Phase', $phase),
                },
                match ($phase) {
                    self::SENIORS => 'Senioren',
                    1 => 'Meisterschaft',
                    default => sprintf('Meisterschaft %d. Phase', $phase),
                },
            );

            // The seniors' teams as in the old app ("RUAG Thun S1"): apart from the same clubs' teams in the
            // championship (their own pages and slugs).
            if (self::SENIORS === $phase) {
                $competitions[$phase]->changeTeamPrefix('S');
            }
            $this->entityManager->persist($competitions[$phase]);
        }

        $groups = $this->groups($import, $competitions, $phaseOf);
        $this->teams($import, $competitions, $groups, $phaseOf);
        $this->entityManager->flush();

        foreach ($import->source->rows(LegacyTable::LeagueMatches) as $row) {
            $phase = $phaseOf[$row->int('MMKat')] ?? 1;
            $this->match($import, $competitions[$phase], $row, $phase);
        }

        $this->entityManager->flush();
    }

    /**
     * A past season's groups without any team are left out (e.g. Bern 2021/22: categories B and C prepared, nobody
     * played); a running season keeps them (teams may still be added).
     *
     * @param array<int, int> $phaseOf
     *
     * @return array<int, int> phase by legacy group number (SgNr) of the groups to import
     */
    private static function withoutEmptyGroups(SeasonImport $import, array $phaseOf): array
    {
        $withTeams = [];

        foreach ($import->source->rows(LegacyTable::Teams) as $row) {
            $withTeams[$row->int('MaSgNr')] = true;
        }

        foreach ($import->source->rows(LegacyTable::Groups) as $row) {
            $group = $row->int('SgNr');
            $phaseOf[$group] ??= 1;

            if ($import->over && !array_key_exists($group, $withTeams)) {
                unset($phaseOf[$group]);
                $import->report->note(sprintf(
                    'Group %s%d without teams: not imported.',
                    $row->string('SgKat'),
                    max(1, $row->int('SgGruppe')),
                ));
            }
        }

        return $phaseOf;
    }

    /**
     * The phase of each group: a group whose teams all played in an earlier group already is a later phase of
     * the season (the old app duplicated the teams for it); the seniors' groups are {@see SENIORS}.
     *
     * @return array<int, int> phase by legacy group number (SgNr)
     */
    private static function phases(SeasonImport $import): array
    {
        $phaseOf = [];

        foreach ($import->source->rows(LegacyTable::Groups) as $row) {
            if (!('S' === $row->string('SgKat') || 1 === $row->int('SgAKat'))) {
                continue;
            }

            $phaseOf[$row->int('SgNr')] = self::SENIORS;
        }

        $teamsOf = [];

        foreach ($import->source->rows(LegacyTable::Teams) as $row) {
            if (array_key_exists($row->int('MaSgNr'), $phaseOf)) {
                continue;
            }

            $teamsOf[$row->int('MaSgNr')][] = $row->int('MaClNr') . '-' . $row->int('MaNr');
        }

        ksort($teamsOf);
        $seen = [];

        foreach ($teamsOf as $group => $keys) {
            $later = [] === array_diff($keys, array_keys($seen));
            $phaseOf[$group] = $later ? 2 : 1;

            if (!$later) {
                $seen += array_fill_keys($keys, value: true);
            }
        }

        return $phaseOf;
    }

    /**
     * @param array<int, Competition> $competitions by phase
     * @param array<int, int> $phaseOf
     *
     * @return array<int, MatchGroup> by legacy group number (SgNr)
     */
    private function groups(SeasonImport $import, array $competitions, array $phaseOf): array
    {
        $categories = [];
        $groups = [];
        // Groups per category: a category's only group is number 1 (Bern numbered them like the groups' ids).
        $groupsOf = [];

        foreach ($import->source->rows(LegacyTable::Groups) as $row) {
            if (!array_key_exists($row->int('SgNr'), $phaseOf)) {
                continue;
            }

            $key = $phaseOf[$row->int('SgNr')] . ':' . $row->string('SgKat');
            $groupsOf[$key] = ($groupsOf[$key] ?? 0) + 1;
        }

        foreach ($import->source->rows(LegacyTable::Groups) as $row) {
            if (!array_key_exists($row->int('SgNr'), $phaseOf)) {
                continue;
            }

            $phase = $phaseOf[$row->int('SgNr')];
            $name = $row->string('SgKat');
            $key = $phase . ':' . $name;

            if (!array_key_exists($key, $categories)) {
                $categories[$key] = new Category($competitions[$phase], 'Kategorie ' . $name, count($categories) + 1);
                $this->entityManager->persist($categories[$key]);
            }

            $number = 1 === $groupsOf[$key] ? 1 : max(1, $row->int('SgGruppe'));
            $group = new MatchGroup($categories[$key], sprintf('Gruppe %s%d', $name, $number));
            $group->publishSchedule($import->season->startsOn);
            $this->entityManager->persist($group);
            $groups[$row->int('SgNr')] = $group;
            $import->report->count('league groups');
        }

        if (array_key_exists(2, $competitions)) {
            $import->report->note('League regrouped during the season: a competition per phase.');
        }

        if (array_key_exists(self::SENIORS, $competitions)) {
            $import->report->note('Seniors\' category: a competition of its own.');
        }

        return $groups;
    }

    /**
     * @param array<int, Competition> $competitions by phase
     * @param array<int, MatchGroup> $groups
     * @param array<int, int> $phaseOf
     */
    private function teams(SeasonImport $import, array $competitions, array $groups, array $phaseOf): void
    {
        $regulars = [];

        foreach ($import->source->rows(LegacyTable::RegularPlayers) as $row) {
            if (1 !== $row->int('Status')) {
                continue;
            }

            $regulars[$row->int('MaNr')][] = $row->int('LizNr');
        }

        $games = self::gamesPerPlayer($import);

        foreach ($import->source->rows(LegacyTable::Teams) as $row) {
            $club = $import->clubs[$row->int('MaClNr')] ?? null;

            if (null === $club) {
                $import->report->note(sprintf('League team %d skipped (club unknown).', $row->int('MaInd')));

                continue;
            }

            $phase = $phaseOf[$row->int('MaSgNr')] ?? 1;
            $key = $phase . ':' . $row->int('MaClNr') . '-' . $row->int('MaNr');
            $team = $this->teamCreator->create($competitions[$phase], $club, $row->int('MaNr'));
            $group = $groups[$row->int('MaSgNr')] ?? null;
            $team->assignTo($group?->category, $group);
            $hall = $import->venues[$row->int('MaHtNr1')] ?? null;
            $ownHall = null !== $hall && $hall->club->id->equals($club->id);

            if (null !== $hall && !$ownHall) {
                $import->report->note(sprintf('%s plays in another club\'s hall: no venue of its own.', $team->name));
            }

            $team->changeContact($import->officials[$row->int('MaCapt')] ?? null, $ownHall ? $hall : null);
            $team->replacePlayers(self::regularPlayers(
                $import,
                $team,
                $regulars[$row->int('MaInd')] ?? [],
                $games[$key] ?? [],
            ));
            $import->leagueTeams[$key] = $team;

            if (null !== $hall) {
                $import->homeHalls[$key] = $hall;
            }

            $import->report->count('league teams');
            // Team numbers and slugs are checked against the database.
            $this->entityManager->flush();
        }
    }

    /**
     * The team's regular players; of more than 3 (older seasons) those with the most games for the team.
     *
     * @param list<int> $licences
     * @param array<int, int> $games games by licence number
     *
     * @return list<Player>
     */
    private static function regularPlayers(SeasonImport $import, Team $team, array $licences, array $games): array
    {
        if (count($licences) > self::REGULAR_PLAYERS) {
            usort($licences, static fn(int $a, int $b): int => ($games[$b] ?? 0) <=> ($games[$a] ?? 0));
            $import->report->note(sprintf(
                '%s had %d regular players: the %d who played most kept.',
                $team->name,
                count($licences),
                self::REGULAR_PLAYERS,
            ));
            $licences = array_slice($licences, offset: 0, length: self::REGULAR_PLAYERS);
        }

        return array_values(array_filter(array_map(
            static fn(int $licence): ?Player => $import->players[$licence] ?? null,
            $licences,
        )));
    }

    /**
     * How many league games each player played for each team.
     *
     * @return array<string, array<int, int>> by team key ("phase:club-team"), then licence number
     */
    private static function gamesPerPlayer(SeasonImport $import): array
    {
        $phaseOf = self::phases($import);
        $games = [];

        foreach ($import->source->rows(LegacyTable::LeagueMatches) as $row) {
            $phase = ($phaseOf[$row->int('MMKat')] ?? 1) . ':';
            $sides = [
                $phase . $row->int('MMMaClNr1') . '-' . $row->int('MMMaNr1') => 'home',
                $phase . $row->int('MMMaClNr2') . '-' . $row->int('MMMaNr2') => 'away',
            ];

            foreach ($import->games($row->int('MMEvNr')) as $game) {
                foreach ($sides as $key => $side) {
                    foreach ($game->{$side} as $licence) {
                        $games[$key][$licence] = ($games[$key][$licence] ?? 0) + 1;
                    }
                }
            }
        }

        return $games;
    }

    private function match(SeasonImport $import, Competition $competition, LegacyRow $row, int $phase): void
    {
        $event = $row->int('MMEvNr');
        $homeKey = $phase . ':' . $row->int('MMMaClNr1') . '-' . $row->int('MMMaNr1');
        $home = $import->leagueTeams[$homeKey] ?? null;
        $away = $import->leagueTeams[$phase . ':' . $row->int('MMMaClNr2') . '-' . $row->int('MMMaNr2')] ?? null;

        if (!$home instanceof Team || !$away instanceof Team) {
            $import->report->note(sprintf('League match %d skipped (team unknown).', $event));

            return;
        }

        $match = new TeamMatch(
            $competition,
            $home,
            $away,
            self::start($import, $event, $import->homeHalls[$homeKey] ?? null),
            $import->venues[$row->int('MMHtNr')] ?? $import->homeHalls[$homeKey] ?? $home->venue,
        );

        if (null !== $home->group) {
            $match->placeInGroup($home->group);
        }

        $this->entityManager->persist($match);
        $import->report->count('league matches');

        // Status 2 = confirmed by the TK, 1 = entered, not confirmed yet: the old standings counted every stored
        // result, confirmed or not.
        $stored = ($row->int('MMPunkt1') + $row->int('MMPunkt2')) > 0;

        if (2 !== $row->int('MMStatus') && !$stored) {
            return;
        }

        if (2 !== $row->int('MMStatus')) {
            $import->report->count('unconfirmed league results');
        }

        $totals = new LegacyTotals(
            $row->int('MMPunkt1'),
            $row->int('MMPunkt2'),
            $row->int('MMsatz1'),
            $row->int('MMSatz2'),
        );

        // Walkover of the whole match: the old app set 10:0 games and 30:0 sets for the team that appeared. The
        // flag stayed when a result was entered later (e.g. 2025/26 match 150: 7:3 with all games); older seasons
        // stored walkovers without the flag (10:0 games, no games stored).
        $games = [$totals->homeGames, $totals->awayGames];
        $unflagged = [] === $import->games($event) && ([10, 0] === $games || [0, 10] === $games);

        if ($unflagged || 1 === $row->int('MMwo') && self::isWalkover($totals)) {
            $match->forfeit($totals->homeGames > $totals->awayGames ? Forfeit::Away : Forfeit::Home);
            $import->report->count('league forfeits');

            return;
        }

        if (1 === $row->int('MMwo')) {
            $import->report->note(sprintf(
                'League match %d: walkover flag ignored, the stored result %d:%d is imported.',
                $event,
                $totals->homeGames,
                $totals->awayGames,
            ));
        }

        ResultImport::record($import, $match, MatchFormat::League3v3, $event, $totals);
    }

    /**
     * The match date with its start time: the event's own time, else – as the old app showed it – the start
     * time of the home team's hall slot, else none (00:00).
     */
    private static function start(SeasonImport $import, int $event, ?Venue $homeHall): ?\DateTimeImmutable
    {
        $start = $import->eventStart($event);

        if (null === $start || $import->eventHasTime($event) || null === $homeHall) {
            return $start;
        }

        $time = $homeHall->defaultStartTime;

        return $start->setTime(hour: (int) $time->format('G'), minute: (int) $time->format('i'));
    }

    private static function isWalkover(LegacyTotals $totals): bool
    {
        $games = [$totals->homeGames, $totals->awayGames];
        $sets = [$totals->homeSets, $totals->awaySets];

        return [10, 0] === $games && [30, 0] === $sets || [0, 10] === $games && [0, 30] === $sets;
    }
}
