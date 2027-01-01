<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Competition\CompetitionType;
use App\Domain\Cup\CupDraw;
use App\Domain\Team\TeamCreator;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\Team;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The cup of a legacy season (PLAN M16): categories 1/2 → A/B, teams with seed and players (MCMann). The
 * bracket is built like the TK's draw (all rounds, byes to the top seeds), then the played matches and
 * walkovers (MCMatches) are put where their teams meet (see {@see LegacyCupBracket}) and the winners
 * advance as in the app – so a season in progress continues in the new app.
 */
final readonly class CupImport
{
    public function __construct(
        private TeamCreator $teamCreator,
        private CupDraw $draw,
        private CupMatchImport $matches,
        private EntityManagerInterface $entityManager,
    ) {}

    public function import(SeasonImport $import): void
    {
        $teams = $import->source->rows(LegacyTable::CupTeams);

        if ([] === $teams) {
            return;
        }

        // A past season's cup without any match stored (Bern 2018/19: teams only) is left out.
        if ($import->over && [] === $import->source->rows(LegacyTable::CupMatches)) {
            $import->report->note('Cup without matches: not imported.');

            return;
        }

        $competition = new Competition($import->season, CompetitionType::Cup, 'Mannschaftscup', 'Cup');
        $this->entityManager->persist($competition);
        $categories = [];
        $teamsByCategory = [];
        $registered = [];

        foreach ($teams as $row) {
            $number = $row->int('CMKat');
            $categories[$number] ??= $this->category($competition, $number);
            $team = $this->team($import, $competition, $categories[$number], $row);

            if (null !== $team) {
                $key = $row->int('CMClNr') . '-' . $row->int('CMMaNr');
                $teamsByCategory[$number][$key] = $team;
                $registered[$number][$key] = [$row->int('CMLiz1'), $row->int('CMLiz2')];
            }
        }

        $rows = [];

        foreach ($import->source->rows(LegacyTable::CupMatches) as $row) {
            $number = self::categoryOf($import, $row, $teamsByCategory);
            $rows[$number][] = self::withTeamsWhoPlayed($import, $row, $registered[$number] ?? []);
        }

        foreach ($categories as $number => $category) {
            $this->bracket($import, $category, $teamsByCategory[$number] ?? [], $rows[$number] ?? []);
        }

        $this->entityManager->flush();
    }

    /**
     * The stored category, or – if its teams aren't both in it – the one they are both in (2016/17 match 401
     * was stored with category 0).
     *
     * @param array<int, array<string, Team>> $teamsByCategory
     */
    private static function categoryOf(SeasonImport $import, LegacyRow $row, array $teamsByCategory): int
    {
        $keys = [
            $row->int('MCMaClNr1') . '-' . $row->int('MCMaNr1'),
            $row->int('MCMaClNr2') . '-' . $row->int('MCMaNr2'),
        ];
        $stored = $row->int('MCKat');
        $fitting = array_keys(array_filter(
            $teamsByCategory,
            static fn(array $teams): bool => [] === array_diff($keys, array_keys($teams)),
        ));

        if (in_array($stored, $fitting, strict: true) || 1 !== count($fitting)) {
            return $stored;
        }

        $import->report->note(sprintf(
            'Cup match %d: stored in category %d, its teams are in category %d.',
            $row->int('MCEvNr'),
            $stored,
            $fitting[0],
        ));

        return $fitting[0];
    }

    /**
     * The teams whose players played: the old app sometimes stored a wrong club or team number (2011/12
     * match 309: team 23-1 of category A for 23-2, whose two players played). A side's stored team is
     * replaced if none of its registered players played and exactly one team of the category has the most
     * of them in the match. Substitutes don't matter – the games are recorded with whoever played.
     *
     * @param array<string, list<int>> $registered the category's teams ("club-team") => registered licences
     */
    private static function withTeamsWhoPlayed(SeasonImport $import, LegacyRow $row, array $registered): LegacyRow
    {
        $games = $import->games($row->int('MCEvNr'));

        foreach (['1' => 'home', '2' => 'away'] as $number => $side) {
            $played = array_values(array_unique(array_merge([], ...array_map(
                static fn(LegacyGame $game): array => 'home' === $side ? $game->home : $game->away,
                $games,
            ))));
            $stored = $row->int('MCMaClNr' . $number) . '-' . $row->int('MCMaNr' . $number);
            $overlap = array_map(
                static fn(array $licences): int => count(array_intersect($licences, array_diff($played, [0]))),
                $registered,
            );

            if (($overlap[$stored] ?? 0) > 0 || [] === $overlap || 0 === max($overlap)) {
                continue;
            }

            $best = array_keys($overlap, max($overlap), strict: true);

            if (1 !== count($best)) {
                continue;
            }

            [$club, $team] = explode('-', $best[0]);
            $row = $row->with(['MCMaClNr' . $number => (int) $club, 'MCMaNr' . $number => (int) $team]);
            $import->report->note(sprintf(
                'Cup match %d: team %s stored, but the players of team %s played – taken as theirs.',
                $row->int('MCEvNr'),
                $stored,
                $best[0],
            ));
        }

        return $row;
    }

    private function category(Competition $competition, int $number): Category
    {
        $category = new Category($competition, 'Kategorie ' . (1 === $number ? 'A' : 'B'), $number);
        $this->entityManager->persist($category);

        return $category;
    }

    private function team(SeasonImport $import, Competition $competition, Category $category, LegacyRow $row): ?Team
    {
        $club = $import->clubs[$row->int('CMClNr')] ?? null;

        if (null === $club) {
            $import->report->note(sprintf('Cup team %d skipped (club unknown).', $row->int('CMInd')));

            return null;
        }

        $team = $this->teamCreator->create($competition, $club, $row->int('CMMaNr'));
        $team->assignTo($category, null);
        $team->changeSeed($row->int('CMSetz') > 0 ? $row->int('CMSetz') : null);
        $team->replacePlayers(array_values(array_filter(array_map(
            static fn(int $licence): ?Player => $import->players[$licence] ?? null,
            [$row->int('CMLiz1'), $row->int('CMLiz2')],
        ))));
        $import->cupTeams[$row->int('CMClNr') . '-' . $row->int('CMMaNr')] = $team;
        $import->report->count('cup teams');
        $this->entityManager->flush();

        return $team;
    }

    /**
     * @param array<string, Team> $teams by "club number-team number"
     * @param list<LegacyRow> $rows the category's legacy matches
     */
    private function bracket(SeasonImport $import, Category $category, array $teams, array $rows): void
    {
        if (count($teams) < 2) {
            return;
        }

        // Builds all rounds from the seeds (renumbered 1…n) and puts the byes into the second round.
        $this->draw->build($category);
        $category->publishBracket($import->season->startsOn);
        $legacy = [];

        foreach ($rows as $row) {
            $legacy[] = new LegacyCupMatch(
                $row->int('MCEvNr'),
                $teams[$row->int('MCMaClNr1') . '-' . $row->int('MCMaNr1')]->seed ?? 0,
                $teams[$row->int('MCMaClNr2') . '-' . $row->int('MCMaNr2')]->seed ?? 0,
                $row->int('MCPunkt1'),
                $row->int('MCPunkt2'),
            );
        }

        $placements = LegacyCupBracket::place(count($teams), $legacy);
        usort(
            $rows,
            static fn(LegacyRow $a, LegacyRow $b): int => self::order($placements, $a) <=> self::order($placements, $b),
        );

        foreach ($rows as $row) {
            $placement = $placements[$row->int('MCEvNr')] ?? null;

            if (null === $placement) {
                $import->report->note(sprintf('Cup match %d skipped (team unknown).', $row->int('MCEvNr')));

                continue;
            }

            if (null !== $placement->winner) {
                $this->matches->import($import, $category, $teams, $row, $placement);
            }
        }

        $this->matches->walkoversFromNextRound($import, $category);
    }

    /**
     * Rounds in order, the match for 3rd place after the final.
     *
     * @param array<int, LegacyCupPlacement> $placements
     *
     * @return array{int, int}
     */
    private static function order(array $placements, LegacyRow $row): array
    {
        $placement = $placements[$row->int('MCEvNr')] ?? null;

        return [$placement->round ?? 0, $placement->slot ?? 0];
    }
}
