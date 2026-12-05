<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Domain\Match\MatchScheduler;
use App\Domain\Match\SetScore;
use App\Domain\Match\Side;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\TeamMatch;
use Doctrine\ORM\EntityManagerInterface;

use function Zenstruck\Foundry\faker;

/**
 * Matches and results of the development data ({@see AppStory}).
 */
final readonly class LeagueScheduleFixture
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MatchScheduler $scheduler,
        private MatchReporter $reporter,
    ) {}

    /**
     * Double round robin per league group (not the M6 generator, just a simple circle method): first half
     * from mid-August, second half mirrored from January, each match on the home venue's weekday. Matches
     * before 1 October 2027 have results; one with a player who did not appear, one with an unknown player;
     * one match is postponed.
     */
    public function create(): void
    {
        $resultsUntil = new \DateTimeImmutable('2027-10-01');
        $matches = [];

        $groups = $this->entityManager->getRepository(MatchGroup::class)->findBy([], ['name' => 'ASC']);

        foreach ($groups as $group) {
            $teams = $this->entityManager->getRepository(Team::class)->findBy(['group' => $group], ['slug' => 'ASC']);

            foreach (self::roundRobin($teams) as $round => $pairings) {
                foreach ($pairings as [$home, $away]) {
                    $matches[] = $this->scheduleMatch($group, $home, $away, $round, count($teams));
                }
            }
        }

        $this->entityManager->flush();

        foreach ($matches as $index => $match) {
            if (!(null !== $match->scheduledAt && $match->scheduledAt < $resultsUntil)) {
                continue;
            }

            $report = self::randomReport($match);
            $report = match ($index) {
                0 => self::withoutPlayerZ($report),
                1 => self::withUnknownPlayerY($report),
                default => $report,
            };
            $this->reporter->enter($match, $report, null);
        }

        $postponed = end($matches);
        \assert($postponed instanceof TeamMatch, description: 'there are matches');
        $this->scheduler->reschedule($postponed, $postponed->scheduledAt?->modify('+2 days'), $postponed->venue, null);
        $this->entityManager->flush();
    }

    /**
     * @param list<Team> $teams
     *
     * @return list<list<array{Team, Team}>> rounds of the first and (mirrored) second half
     */
    private static function roundRobin(array $teams): array
    {
        $slots = (count($teams) % 2) === 1 ? [...$teams, null] : $teams;
        $count = count($slots);
        $firstHalf = [];

        for ($round = 0; $round < ($count - 1); ++$round) {
            $pairings = [];

            for ($i = 0; $i < intdiv($count, num2: 2); ++$i) {
                [$a, $b] = [$slots[$i], $slots[$count - 1 - $i]];

                if (null !== $a && null !== $b) {
                    $pairings[] = 0 === (($round + $i) % 2) ? [$a, $b] : [$b, $a];
                }
            }

            $firstHalf[] = $pairings;
            // Circle method: the first slot stays, the others rotate.
            $slots = [$slots[0], $slots[$count - 1], ...array_slice($slots, offset: 1, length: $count - 2)];
        }

        $secondHalf = array_map(static fn(array $pairings): array => array_map(static fn(array $pairing): array => [
            $pairing[1],
            $pairing[0],
        ], $pairings), $firstHalf);

        return [...$firstHalf, ...$secondHalf];
    }

    private function scheduleMatch(MatchGroup $group, Team $home, Team $away, int $round, int $teams): TeamMatch
    {
        $league = $group->category->competition;
        $roundsPerHalf = ($teams % 2) === 1 ? $teams : $teams - 1;
        $start = $round < $roundsPerHalf ? $league->firstHalfFrom : $league->secondHalfFrom;
        \assert(null !== $start, description: 'the league has halves');
        $weekStart = $start->modify(sprintf('monday this week +%d weeks', ($round % $roundsPerHalf) * 2));
        $venue = $home->venue;
        $day = null === $venue ? $weekStart : $weekStart->modify(sprintf('+%d days', $venue->weekday->isoNumber() - 1));
        $time = null === $venue ? '20:00' : $venue->defaultStartTime->format('H:i');

        return $this->scheduler->createLeagueMatch($group, $home, $away, $day->modify($time), $venue);
    }

    private static function randomReport(TeamMatch $match): MatchReport
    {
        $format = $match->competition->format;
        $players = [
            Side::Home->value => $match->homeTeam?->players() ?? [],
            Side::Away->value => $match->awayTeam?->players() ?? [],
        ];
        $lineup = [];

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $index => $position) {
                $lineup[$position] = $players[$side->value][$index] ?? null;
            }
        }

        $games = [];

        foreach ($format->games() as $definition) {
            $games[$definition->number] = self::randomGame();
        }

        return new MatchReport(
            $lineup,
            [
                Side::Home->value => array_slice($players[Side::Home->value], offset: 0, length: 2),
                Side::Away->value => array_slice($players[Side::Away->value], offset: 0, length: 2),
            ],
            $games,
            $match->scheduledAt,
            $match->scheduledAt?->modify('+2 hours'),
            null,
        );
    }

    /**
     * The away team appeared with two players: nobody at Z, its games (C-Z, A-Z, B-Z) are walkovers.
     */
    private static function withoutPlayerZ(MatchReport $report): MatchReport
    {
        $lineup = $report->lineup;
        unset($lineup['Z']);
        $walkover = GameResult::walkover(Side::Home, MatchFormat::SETS_TO_WIN);

        return new MatchReport(
            $lineup,
            $report->doubles,
            [3 => $walkover, 5 => $walkover, 8 => $walkover] + $report->games,
            $report->startedAt,
            $report->endedAt,
            'Gast nur zu zweit angetreten.',
        );
    }

    /**
     * Y played but is not in the player list (e.g. no licence yet).
     */
    private static function withUnknownPlayerY(MatchReport $report): MatchReport
    {
        return new MatchReport(
            ['Y' => null] + $report->lineup,
            $report->doubles,
            $report->games,
            $report->startedAt,
            $report->endedAt,
            'Spieler Y hat noch keine Lizenz.',
        );
    }

    private static function randomGame(): GameResult
    {
        $faker = faker();
        $won = [Side::Home->value => 0, Side::Away->value => 0];
        $sets = [];

        while (max($won) < MatchFormat::SETS_TO_WIN) {
            $winner = $faker->boolean() ? Side::Home : Side::Away;
            $loserPoints = $faker->boolean(15) ? $faker->numberBetween(10, 14) : $faker->numberBetween(2, 9);
            $sets[] = SetScore::wonBy($winner, $loserPoints);
            ++$won[$winner->value];
        }

        return GameResult::fromSets($sets, MatchFormat::SETS_TO_WIN);
    }
}
