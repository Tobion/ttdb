<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Cup\CupAdvancement;
use App\Domain\Match\Forfeit;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use App\Entity\Category;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * One played cup match or walkover of a legacy season (PLAN M16), put at its place in the bracket built by
 * {@see CupImport}; the winner advances as in the app.
 */
final readonly class CupMatchImport
{
    private const int GAMES_TO_WIN = 3;

    public function __construct(
        private CupAdvancement $advancement,
        private TeamMatchRepository $matches,
        private EntityManagerInterface $entityManager,
    ) {}

    /**
     * @param array<string, Team> $teams
     */
    public function import(
        SeasonImport $import,
        Category $category,
        array $teams,
        LegacyRow $row,
        LegacyCupPlacement $placement,
    ): void {
        $event = $row->int('MCEvNr');
        $home = $teams[$row->int('MCMaClNr1') . '-' . $row->int('MCMaNr1')];
        $away = $teams[$row->int('MCMaClNr2') . '-' . $row->int('MCMaNr2')];
        $match = $this->bracketMatch($category, $placement);

        if ($match->hasResult()) {
            $import->report->note(sprintf('Cup match %d skipped (its bracket position has a result).', $event));

            return;
        }

        $paired = null !== $match->homeTeam || null !== $match->awayTeam;

        if ($paired && !self::sameTeams($match, $home, $away)) {
            $import->report->note(sprintf('Cup match %d: teams differ from the bracket, taken as stored.', $event));
        }

        $match->pairCupTeams($home, $away);
        // Imported as played; the schedule history (MatchScheduler) is for changes in the app.
        $match->reschedule($import->eventStart($event), null);
        $import->report->count('cup matches');

        $placement->walkover ? $this->walkover($import, $match, $placement) : $this->result($import, $match, $row);

        if (!$this->advancement->afterResultChange($match)) {
            $import->report->note(sprintf('Cup match %d: the next round already has another result.', $event));
        }

        $this->entityManager->flush();
    }

    /**
     * A bracket match without stored result whose winner is clear from the next round – exactly one of its
     * teams played there (2011/12: Radio Ferns 2 – Swiss Re 1 not stored, Radio Ferns 2 in the semi-final) –
     * is a walkover for that team: the old app often didn't store walkovers at all.
     */
    public function walkoversFromNextRound(SeasonImport $import, Category $category): void
    {
        $matches = [];

        foreach ($this->matches->findBy(['category' => $category]) as $match) {
            $matches[($match->cupRound ?? 0) . '-' . ($match->bracketSlot ?? 0)] = $match;
        }

        foreach ($matches as $match) {
            $next = $matches[(($match->cupRound ?? 0) + 1) . '-' . (($match->bracketSlot ?? 0) >> 1)] ?? null;
            $home = $match->homeTeam;
            $away = $match->awayTeam;

            if (null === $next || null === $home || null === $away || $match->hasResult()) {
                continue;
            }

            $nextTeams = [$next->homeTeam?->id->toRfc4122(), $next->awayTeam?->id->toRfc4122()];
            $homeWentOn = in_array($home->id->toRfc4122(), $nextTeams, strict: true);

            if ($homeWentOn === in_array($away->id->toRfc4122(), $nextTeams, strict: true)) {
                continue;
            }

            $match->forfeit($homeWentOn ? Forfeit::Away : Forfeit::Home);
            $match->markEntered(null, $match->scheduledAt ?? $import->season->startsOn);
            $import->report->count('cup walkovers');
            $import->report->note(sprintf(
                '%s, round %d: %s – %s not stored, %s played the next round – walkover.',
                $category->name,
                $match->cupRound ?? 0,
                $home->name,
                $away->name,
                ($homeWentOn ? $home : $away)->name,
            ));
        }

        $this->entityManager->flush();
    }

    private function bracketMatch(Category $category, LegacyCupPlacement $placement): TeamMatch
    {
        $match = $this->matches->findOneBy([
            'category' => $category,
            'cupRound' => $placement->round,
            'bracketSlot' => $placement->slot,
        ]);

        if ($match instanceof TeamMatch) {
            return $match;
        }

        // The match for 3rd place (and a first-round match the draw left out as a bye) are not built.
        $match = new TeamMatch($category->competition, null, null);
        $match->placeInBracket($category, $placement->round, $placement->slot);
        $this->entityManager->persist($match);

        return $match;
    }

    private function walkover(SeasonImport $import, TeamMatch $match, LegacyCupPlacement $placement): void
    {
        $match->forfeit(Side::Home === $placement->winner ? Forfeit::Away : Forfeit::Home);
        $match->markEntered(null, $match->scheduledAt ?? $import->season->startsOn);
        $import->report->count('cup walkovers');
    }

    private static function sameTeams(TeamMatch $match, Team $home, Team $away): bool
    {
        $ids = static fn(?Team ...$teams): array => array_map(
            static fn(?Team $team): string => $team?->id->toRfc4122() ?? '',
            $teams,
        );
        $expected = $ids($home, $away);
        $actual = $ids($match->homeTeam, $match->awayTeam);
        sort($expected);
        sort($actual);

        return $expected === $actual;
    }

    private function result(SeasonImport $import, TeamMatch $match, LegacyRow $row): void
    {
        $event = $row->int('MCEvNr');
        ResultImport::record(
            $import,
            $match,
            MatchFormat::Cup2v2,
            $event,
            new LegacyTotals($row->int('MCPunkt1'), $row->int('MCPunkt2'), $row->int('MCSatz1'), $row->int('MCSatz2')),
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
