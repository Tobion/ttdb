<?php

declare(strict_types=1);

namespace App\Tests\Integration\Query;

use App\Domain\Match\Forfeit;
use App\Domain\Match\GameResult;
use App\Domain\Match\GameType;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\SetScore;
use App\Domain\Match\Side;
use App\Domain\Standings\RuleSet;
use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\TeamFactory;
use App\Query\StandingsEntry;
use App\Query\StandingsQuery;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\save;

/**
 * Standings from stored matches (totals per match computed in SQL), hand-calculated expectations.
 */
#[ResetDatabase]
final class StandingsQueryTest extends KernelTestCase
{
    #[Test]
    public function sumsGamesSetsAndBallsOfFinishedMatches(): void
    {
        [$group, $alpha, $beta, $gamma] = self::group(RuleSet::Firmensport, 'Alpha', 'Beta', 'Gamma');
        // Alpha – Beta 7:3: each game 3:0 sets of 11:5, so Alpha 21:9 sets and 7×33+3×15 : 7×15+3×33 balls.
        self::played($group, $alpha, $beta, 7);
        // Gamma – Alpha forfeit of Gamma: 0:10 as if every game was a walkover (30 sets, 330 balls for Alpha);
        // Beta – Gamma still open.
        $forfeit = self::match($group, $gamma, $alpha);
        $forfeit->forfeit(Forfeit::Home);
        save($forfeit);
        save(self::match($group, $beta, $gamma));

        $rows = self::summary(self::query()->forGroup($group));

        self::assertSame(
            [
                'Alpha 1' => '1 2 2-0-0 17:3 sets 51:9 balls 606:204 pts 17',
                'Beta 1' => '2 1 0-0-1 3:7 sets 9:21 balls 204:276 pts 3',
                'Gamma 1' => '3 1 0-0-1 0:10 sets 0:30 balls 0:330 pts 0',
            ],
            $rows,
        );
    }

    #[Test]
    public function aWalkoverCounts33BallsAndAForfeitOfBothTeamsNothing(): void
    {
        [$group, $alpha, $beta, $gamma] = self::group(RuleSet::Firmensport, 'Alpha', 'Beta', 'Gamma');
        // Alpha – Beta 7:3, games 1 and 2 walkovers for Alpha, game 8 for Beta (STT example: 3:0 sets, 33:0 balls):
        // Alpha 7×33 + 2×15 = 261 balls, Beta 5×15 + 3×33 = 174. Both at fault: 0:0 (a draw without points).
        self::played($group, $alpha, $beta, 7, walkovers: [1, 2, 8]);
        $both = self::match($group, $beta, $gamma);
        $both->forfeit(Forfeit::Both);
        save($both);

        self::assertSame(
            [
                'Alpha 1' => '1 1 1-0-0 7:3 sets 21:9 balls 261:174 pts 7',
                'Beta 1' => '2 2 0-1-1 3:7 sets 9:21 balls 174:261 pts 3',
                'Gamma 1' => '3 1 0-1-0 0:0 sets 0:0 balls 0:0 pts 0',
            ],
            self::summary(self::query()->forGroup($group)),
        );
    }

    #[Test]
    public function withoutAnyBallsLikeImportedResultsWalkoversAndForfeitsCountSetsOnly(): void
    {
        [$group, $alpha, $beta, $gamma] = self::group(RuleSet::Firmensport, 'Alpha', 'Beta', 'Gamma');
        self::played($group, $alpha, $beta, 7, walkovers: [1], setCountsOnly: true);
        $forfeit = self::match($group, $gamma, $alpha);
        $forfeit->forfeit(Forfeit::Away);
        save($forfeit);

        self::assertSame(
            [
                'Gamma 1' => '1 1 1-0-0 10:0 sets 30:0 balls 0:0 pts 10',
                'Alpha 1' => '2 2 1-0-1 7:13 sets 21:39 balls 0:0 pts 7',
                'Beta 1' => '3 1 0-0-1 3:7 sets 9:21 balls 0:0 pts 3',
            ],
            self::summary(self::query()->forGroup($group)),
        );
    }

    #[Test]
    public function sttPointsAndThreeWayTieDecidedByDifferences(): void
    {
        [$group, $alpha, $beta, $gamma] = self::group(RuleSet::Stt, 'Alpha', 'Beta', 'Gamma');
        // Every team wins one match 6:4 (3 points) and loses one 4:6 (1 point): 4 points each and equal
        // game, set and ball differences (0), so all three share rank 1.
        self::played($group, $alpha, $beta, 6);
        self::played($group, $beta, $gamma, 6);
        self::played($group, $gamma, $alpha, 6);

        self::assertSame(
            ['1 Alpha 1 4', '1 Beta 1 4', '1 Gamma 1 4'],
            array_map(static fn(StandingsEntry $entry): string => sprintf(
                '%d %s %d',
                $entry->rank,
                $entry->team->name,
                $entry->totals->points,
            ), self::query()->forGroup($group)),
        );
    }

    #[Test]
    public function withdrawnTeamLosesAllMatchesAndIsPlacedLast(): void
    {
        [$group, $alpha, $beta, $gamma] = self::group(RuleSet::Firmensport, 'Alpha', 'Beta', 'Gamma');
        self::played($group, $alpha, $beta, 9);
        self::played($group, $gamma, $beta, 4);
        save(self::match($group, $alpha, $gamma));
        $alpha->withdraw(new \DateTimeImmutable('2027-10-01'));
        save($alpha);

        $rows = self::query()->forGroup($group);

        self::assertSame(
            ['Beta 1', 'Gamma 1', 'Alpha 1'],
            array_map(static fn(StandingsEntry $entry): string => $entry->team->name, $rows),
        );
        self::assertSame(16, $rows[0]->totals->points, 'Beta: 10 against the withdrawn Alpha (instead of 1) + 6');
        self::assertSame(14, $rows[1]->totals->points, 'Gamma: 4 + 10 for the open match against Alpha');
        self::assertTrue($rows[2]->withdrawn);
        self::assertSame(3, $rows[2]->rank);
        self::assertSame([2, 0, 20], [
            $rows[2]->totals->played,
            $rows[2]->totals->gamesWon,
            $rows[2]->totals->gamesLost,
        ]);
        self::assertSame(
            [0, 60, 0, 660],
            [
                $rows[2]->totals->setsWon,
                $rows[2]->totals->setsLost,
                $rows[2]->totals->ballsWon,
                $rows[2]->totals->ballsLost,
            ],
            'Both matches count as forfeits: the played games are ignored',
        );
    }

    /**
     * @return array{MatchGroup, Team, Team, Team}
     */
    private static function group(RuleSet $ruleSet, string $first, string $second, string $third): array
    {
        $competition = CompetitionFactory::createOne();
        $category = CategoryFactory::createOne(['competition' => $competition]);
        $group = MatchGroupFactory::createOne(['category' => $category, 'ruleSet' => $ruleSet]);

        return [$group, self::team($group, $first), self::team($group, $second), self::team($group, $third)];
    }

    private static function team(MatchGroup $group, string $name): Team
    {
        $team = TeamFactory::createOne([
            'competition' => $group->category->competition,
            'club' => ClubFactory::new(['shortName' => $name]),
            'number' => 1,
        ]);
        $team->assignTo($group->category, $group);
        save($team);

        return $team;
    }

    private static function match(MatchGroup $group, Team $home, Team $away): TeamMatch
    {
        $match = new TeamMatch($group->category->competition, $home, $away, new \DateTimeImmutable('2027-09-01 20:00'));
        $match->placeInGroup($group);

        return $match;
    }

    /**
     * The home team wins the first $homeGames games 3:0 (11:5 each set), the away team the rest.
     *
     * @param list<int> $walkovers games won by walkover instead
     * @param bool $setCountsOnly like imported results: 3:0 without ball points
     */
    private static function played(
        MatchGroup $group,
        Team $home,
        Team $away,
        int $homeGames,
        array $walkovers = [],
        bool $setCountsOnly = false,
    ): void {
        $match = self::match($group, $home, $away);

        foreach (MatchFormat::League3v3->games() as $definition) {
            $winner = $definition->number <= $homeGames ? Side::Home : Side::Away;
            $players = GameType::Double === $definition->type ? [null, null] : [null];
            $match->recordGame(
                $definition,
                match (true) {
                    in_array($definition->number, $walkovers, strict: true) => GameResult::walkover($winner, 3),
                    $setCountsOnly => Side::Home === $winner
                        ? GameResult::fromSetCount(3, 0, 3)
                        : GameResult::fromSetCount(0, 3, 3),
                    default => GameResult::fromSets(
                        array_fill(start_index: 0, count: 3, value: SetScore::wonBy($winner, 5)),
                        3,
                    ),
                },
                $players,
                $players,
            );
        }

        $match->complete();
        flush_after(static fn() => save($match));
    }

    private static function query(): StandingsQuery
    {
        $query = self::getContainer()->get(StandingsQuery::class);
        \assert($query instanceof StandingsQuery, description: 'standings query service');

        return $query;
    }

    /**
     * @param list<StandingsEntry> $entries
     *
     * @return array<string, string>
     */
    private static function summary(array $entries): array
    {
        $rows = [];

        foreach ($entries as $entry) {
            $t = $entry->totals;
            $rows[$entry->team->name] = sprintf(
                '%d %d %d-%d-%d %d:%d sets %d:%d balls %d:%d pts %d',
                $entry->rank,
                $t->played,
                $t->won,
                $t->drawn,
                $t->lost,
                $t->gamesWon,
                $t->gamesLost,
                $t->setsWon,
                $t->setsLost,
                $t->ballsWon,
                $t->ballsLost,
                $t->points,
            );
        }

        return $rows;
    }
}
