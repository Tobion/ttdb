<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Competition\CompetitionType;
use App\Domain\Match\MatchFormat;
use App\Domain\Team\TeamCreator;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\TeamMatch;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The cup of a legacy season (PLAN M16): categories 1/2 → A/B, teams with seed and players (MCMann), matches
 * per round (MCMatches). The old app stored no bracket positions or byes: within a round the matches are
 * placed in the order of their event numbers; the pairings are imported as they are.
 */
final readonly class CupImport
{
    private const int GAMES_TO_WIN = 3;

    public function __construct(
        private TeamCreator $teamCreator,
        private EntityManagerInterface $entityManager,
    ) {}

    public function import(SeasonImport $import): void
    {
        $teams = $import->source->rows(LegacyTable::CupTeams);

        if ([] === $teams) {
            return;
        }

        $competition = new Competition($import->season, CompetitionType::Cup, 'Mannschaftscup');
        $this->entityManager->persist($competition);
        $categories = [];

        foreach ($teams as $row) {
            $categories[$row->int('CMKat')] ??= $this->category($import, $competition, $row->int('CMKat'));
            $category = $categories[$row->int('CMKat')];
            $this->team($import, $competition, $category, $row);
        }

        $slots = [];

        foreach ($import->source->rows(LegacyTable::CupMatches) as $row) {
            $categories[$row->int('MCKat')] ??= $this->category($import, $competition, $row->int('MCKat'));
            $category = $categories[$row->int('MCKat')];
            $key = $row->int('MCKat') . '-' . $row->int('MCRunde');
            $slots[$key] = ($slots[$key] ?? 0) + 1;
            $this->match($import, $competition, $category, $row, $slots[$key]);
        }

        $this->entityManager->flush();
    }

    private function category(SeasonImport $import, Competition $competition, int $number): Category
    {
        $category = new Category($competition, 'Kategorie ' . (1 === $number ? 'A' : 'B'), $number);
        $category->publishBracket($import->season->startsOn);
        $this->entityManager->persist($category);

        return $category;
    }

    private function team(SeasonImport $import, Competition $competition, Category $category, LegacyRow $row): void
    {
        $club = $import->clubs[$row->int('CMClNr')] ?? null;

        if (null === $club) {
            $import->report->note(sprintf('Cup team %d skipped (club unknown).', $row->int('CMInd')));

            return;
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
    }

    private function match(
        SeasonImport $import,
        Competition $competition,
        Category $category,
        LegacyRow $row,
        int $slot,
    ): void {
        $event = $row->int('MCEvNr');
        $match = new TeamMatch(
            $competition,
            $import->cupTeams[$row->int('MCMaClNr1') . '-' . $row->int('MCMaNr1')] ?? null,
            $import->cupTeams[$row->int('MCMaClNr2') . '-' . $row->int('MCMaNr2')] ?? null,
            $import->eventStart($event),
        );
        $match->placeInBracket($category, $row->int('MCRunde'), $slot);
        $this->entityManager->persist($match);
        $import->report->count('cup matches');

        if (($row->int('MCPunkt1') + $row->int('MCPunkt2')) > 0) {
            ResultImport::record(
                $import,
                $match,
                MatchFormat::Cup2v2,
                $event,
                new LegacyTotals(
                    $row->int('MCPunkt1'),
                    $row->int('MCPunkt2'),
                    $row->int('MCSatz1'),
                    $row->int('MCSatz2'),
                ),
            );

            // A cup match ends once a team has 3 games – one with fewer was not finished.
            if (max($match->homeGames ?? 0, $match->awayGames ?? 0) < self::GAMES_TO_WIN) {
                $import->report->note(sprintf(
                    'Cup match %d ended undecided (%d:%d): the team with more games counts as winner.',
                    $event,
                    $match->homeGames ?? 0,
                    $match->awayGames ?? 0,
                ));
            }
        }
    }
}
