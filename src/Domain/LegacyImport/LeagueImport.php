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
use Doctrine\ORM\EntityManagerInterface;

/**
 * The championship of a legacy season (PLAN M16): categories with their group (Spielgruppen), teams with
 * captain, venue and regular players (Mannschaften, Spielerstatus) and the matches (MMMatches) with lineup
 * and games rebuilt from the stored games ({@see LineupReconstructor}).
 */
final readonly class LeagueImport
{
    public function __construct(
        private TeamCreator $teamCreator,
        private EntityManagerInterface $entityManager,
    ) {}

    public function import(SeasonImport $import): void
    {
        $competition = new Competition($import->season, CompetitionType::League, 'Mannschaftsmeisterschaft');
        $this->entityManager->persist($competition);
        $groups = $this->groups($import, $competition);
        $this->teams($import, $competition, $groups);
        $this->entityManager->flush();

        foreach ($import->source->rows(LegacyTable::LeagueMatches) as $row) {
            $this->match($import, $competition, $row);
        }

        $this->entityManager->flush();
    }

    /**
     * @return array<int, MatchGroup> by legacy group number (SgNr)
     */
    private function groups(SeasonImport $import, Competition $competition): array
    {
        $categories = [];
        $groups = [];

        foreach ($import->source->rows(LegacyTable::Groups) as $row) {
            $name = $row->string('SgKat');

            if (!array_key_exists($name, $categories)) {
                $categories[$name] = new Category($competition, 'Kategorie ' . $name, count($categories) + 1);
                $this->entityManager->persist($categories[$name]);
            }

            $group = new MatchGroup($categories[$name], sprintf('Gruppe %s%d', $name, max(1, $row->int('SgGruppe'))));
            $group->publishSchedule($import->season->startsOn);
            $this->entityManager->persist($group);
            $groups[$row->int('SgNr')] = $group;
            $import->report->count('league groups');
        }

        return $groups;
    }

    /**
     * @param array<int, MatchGroup> $groups
     */
    private function teams(SeasonImport $import, Competition $competition, array $groups): void
    {
        $regulars = [];

        foreach ($import->source->rows(LegacyTable::RegularPlayers) as $row) {
            if (1 !== $row->int('Status')) {
                continue;
            }

            $regulars[$row->int('MaNr')][] = $row->int('LizNr');
        }

        foreach ($import->source->rows(LegacyTable::Teams) as $row) {
            $club = $import->clubs[$row->int('MaClNr')] ?? null;

            if (null === $club) {
                $import->report->note(sprintf('League team %d skipped (club unknown).', $row->int('MaInd')));

                continue;
            }

            $team = $this->teamCreator->create($competition, $club, $row->int('MaNr'));
            $group = $groups[$row->int('MaSgNr')] ?? null;
            $team->assignTo($group?->category, $group);
            $team->changeContact(
                $import->officials[$row->int('MaCapt')] ?? null,
                $import->venues[$row->int('MaHtNr1')] ?? null,
            );
            $team->replacePlayers(array_values(array_filter(array_map(
                static fn(int $licence): ?Player => $import->players[$licence] ?? null,
                $regulars[$row->int('MaInd')] ?? [],
            ))));
            $import->leagueTeams[$row->int('MaClNr') . '-' . $row->int('MaNr')] = $team;
            $import->report->count('league teams');
            // Team numbers and slugs are checked against the database.
            $this->entityManager->flush();
        }
    }

    private function match(SeasonImport $import, Competition $competition, LegacyRow $row): void
    {
        $event = $row->int('MMEvNr');
        $home = $import->leagueTeams[$row->int('MMMaClNr1') . '-' . $row->int('MMMaNr1')] ?? null;
        $away = $import->leagueTeams[$row->int('MMMaClNr2') . '-' . $row->int('MMMaNr2')] ?? null;

        if (!$home instanceof Team || !$away instanceof Team) {
            $import->report->note(sprintf('League match %d skipped (team unknown).', $event));

            return;
        }

        $match = new TeamMatch(
            $competition,
            $home,
            $away,
            self::start($import, $event, $home),
            $import->venues[$row->int('MMHtNr')] ?? $home->venue,
        );

        if (null !== $home->group) {
            $match->placeInGroup($home->group);
        }

        $this->entityManager->persist($match);
        $import->report->count('league matches');

        if (2 !== $row->int('MMStatus')) {
            return;
        }

        $totals = new LegacyTotals(
            $row->int('MMPunkt1'),
            $row->int('MMPunkt2'),
            $row->int('MMsatz1'),
            $row->int('MMSatz2'),
        );

        if (1 === $row->int('MMwo')) {
            // Walkover of the whole match: the old app set 10:0 games and 30:0 sets for the team that appeared.
            // The flag stayed when a result was entered later (e.g. 2025/26 match 150: 7:3 with all games).
            if (self::isWalkover($totals)) {
                $match->forfeit($totals->homeGames > $totals->awayGames ? Forfeit::Away : Forfeit::Home);
                $import->report->count('league forfeits');

                return;
            }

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
     * time of the home team's hall slot (its venue), else none (00:00).
     */
    private static function start(SeasonImport $import, int $event, Team $home): ?\DateTimeImmutable
    {
        $start = $import->eventStart($event);

        if (null === $start || $import->eventHasTime($event) || null === $home->venue) {
            return $start;
        }

        $time = $home->venue->defaultStartTime;

        return $start->setTime(hour: (int) $time->format('G'), minute: (int) $time->format('i'));
    }

    private static function isWalkover(LegacyTotals $totals): bool
    {
        $games = [$totals->homeGames, $totals->awayGames];
        $sets = [$totals->homeSets, $totals->awaySets];

        return [10, 0] === $games && [30, 0] === $sets || [0, 10] === $games && [0, 30] === $sets;
    }
}
