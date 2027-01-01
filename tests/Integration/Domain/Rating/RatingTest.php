<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Rating;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use App\Domain\Rating\ClosingMode;
use App\Domain\Rating\EloRangeEditor;
use App\Domain\Rating\EloRangeTable;
use App\Domain\Rating\EloRangeTables;
use App\Domain\Rating\RatingImpossible;
use App\Domain\Rating\SeasonRatingClosing;
use App\Entity\Classification;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Factory\ClassificationFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PlayerFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Query\CareerStats;
use App\Query\PlayerCareerQuery;
use App\Query\PlayerRatingQuery;
use App\Query\PlayerSeasonQuery;
use App\Query\SeasonOverviewQuery;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * The Elo rating with the database (SPEC §2.5): recalculated when results and classifications are saved, and
 * frozen when a season is closed.
 */
#[ResetDatabase]
final class RatingTest extends KernelTestCase
{
    #[Test]
    public function savingAMatchRatesItsPlayedSingles(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        [$match, $home, $away] = $this->match($season, '2031-10-06 19:30', walkoverGame: 3);

        // Game 3 (C-Z) is a walkover, the doubles does not count: 8 singles, every player starting at 600
        self::assertSame(16, (int) $this->connection()->fetchOne('SELECT sum(games) FROM rating_day'));
        // A wins A-X, A-Z, A-Y: 600 + 3 × 7.5
        self::assertSame(
            ['games' => 3, 'wins' => 3, 'rating_before' => 600, 'rating' => 623],
            $this->day($home[0], '2031-10-06'),
        );
        // Z lost only A-Z and B-Z (C-Z was a walkover)
        self::assertSame(
            ['games' => 2, 'wins' => 0, 'rating_before' => 600, 'rating' => 585],
            $this->day($away[2], '2031-10-06'),
        );
        self::assertInstanceOf(TeamMatch::class, $match);
    }

    #[Test]
    public function aClassificationWithResetSetsTheStartingEloAndSurvivesRecalculations(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        [, $home] = $this->match($season, '2031-10-06 19:30');

        $this->entityManager()->persist(
            new Classification(
                $home[0],
                8,
                false,
                new \DateTimeImmutable('2031-11-01'),
                new \DateTimeImmutable(),
                null,
                resetsRating: true,
            ),
        );
        $this->entityManager()->flush();

        $reset = ['games' => 0, 'wins' => 0, 'rating_before' => 1075, 'rating' => 1075];
        self::assertSame($reset, $this->day($home[0], '2031-11-01'));

        // a later match replays the season: the reset is applied again
        $this->match($season, '2031-11-10 19:30', home: $home);
        self::assertSame($reset, $this->day($home[0], '2031-11-01'));
        self::assertSame(1075, $this->day($home[0], '2031-11-10')['rating_before']);
    }

    #[Test]
    public function thePlayerPageShowsTheEloChangePerMatch(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        [$first, $home] = $this->match($season, '2031-10-06 19:30');
        [$second] = $this->match($season, '2031-10-13 19:30', home: $home);
        // two matches on the same day: each its own singles, from the ratings at the start of the day
        [$third] = $this->match($season, '2031-10-20 19:30', home: $home);
        [$fourth] = $this->match($season, '2031-10-20 20:30', home: $home);
        $query = self::getContainer()->get(PlayerSeasonQuery::class);
        self::assertInstanceOf(PlayerSeasonQuery::class, $query);

        $stats = $query->forSeason($home[0], $season, [$season]);

        // one match on the day: exactly the day's change (3 wins against new players: 600 → 623)
        self::assertSame(23, $stats->eloChange($first));
        $day = $this->day($home[0], '2031-10-13');
        self::assertSame($day['rating'] - $day['rating_before'], $stats->eloChange($second));
        $day = $this->day($home[0], '2031-10-20');
        self::assertSame($stats->eloChange($third), $stats->eloChange($fourth), 'the same games from the same ratings');
        self::assertEqualsWithDelta(
            $day['rating'] - $day['rating_before'],
            (int) $stats->eloChange($third) + (int) $stats->eloChange($fourth),
            1,
        );
    }

    #[Test]
    public function matchesOnTheSameDayInTwoRegionsEachShowTheirEloChange(): void
    {
        $zurich = SeasonFactory::new()->forYear(2031)->create();
        $bern = SeasonFactory::new(['region' => RegionFactory::createOne(['slug' => 'be'])])->forYear(2031)->create();
        [$first, $home] = $this->match($zurich, '2031-10-06 19:30');
        [$second] = $this->match($bern, '2031-10-06 20:30', home: $home);
        $query = self::getContainer()->get(PlayerSeasonQuery::class);
        self::assertInstanceOf(PlayerSeasonQuery::class, $query);

        // One history row for the day (3 + 3 singles), whichever season it belongs to.
        $day = $this->day($home[0], '2031-10-06');
        self::assertSame(6, $day['games']);
        $inZurich = $query->forSeason($home[0], $zurich, [$zurich])->eloChange($first);
        $inBern = $query->forSeason($home[0], $bern, [$bern])->eloChange($second);

        // Each match its own singles from the start-of-day ratings – not the whole day's change twice.
        self::assertNotNull($inZurich);
        self::assertSame($inZurich, $inBern, 'the same games from the same ratings');
        self::assertEqualsWithDelta($day['rating'] - $day['rating_before'], 2 * $inZurich, 1);
    }

    #[Test]
    public function careerStatsCountOnlyPlayedGames(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        [, $home, $away] = $this->match($season, '2031-10-06 19:30', walkoverGame: 3);
        $query = self::getContainer()->get(PlayerCareerQuery::class);
        self::assertInstanceOf(PlayerCareerQuery::class, $query);

        // C played C-Z (walkover), C-Y and C-X: two singles count
        $stats = $query->stats($home[2]);
        self::assertCount(2, $stats->singles());
        self::assertSame([2, 0], CareerStats::record($stats->singles()));
        self::assertSame(600, $stats->bestWin()?->opponentRating);

        // A played the doubles with B
        $stats = $query->stats($home[0]);
        self::assertCount(1, $stats->doubles());
        self::assertSame($home[1]->id->toRfc4122(), $stats->partner()['person']->id ?? null);
        self::assertSame(623, $stats->highest['rating'] ?? null);
        self::assertSame(1, $stats->highest['classification'], 'built-in STT ranges: up to 629 is class 1');
        self::assertSame(3, $stats->longestStreak()['length'] ?? null);
        self::assertSame($away[0]->id->toRfc4122(), $stats->singles()[0]->opponent()?->id, 'A-X first');
    }

    #[Test]
    public function theSeasonOverviewNamesTheRisingStarAndTheMostActivePlayer(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        [, $home] = $this->match($season, '2031-10-06 19:30');
        // A plays a second match: most singles; A, B and C win all theirs, A twice as often
        $this->match($season, '2031-10-13 19:30', home: [$home[0], ...PlayerFactory::createMany(2)]);
        $query = self::getContainer()->get(SeasonOverviewQuery::class);
        self::assertInstanceOf(SeasonOverviewQuery::class, $query);

        $overview = $query->forSeason($season);

        self::assertSame($home[0]->id->toRfc4122(), $overview->mostActive?->player);
        self::assertSame(8, $overview->mostActive->games, '6 singles and 2 doubles');
        self::assertSame(20, $overview->games, 'two matches of 9 singles and 1 doubles');
        self::assertSame($home[0]->id->toRfc4122(), $overview->risingStar?->player);
        self::assertGreaterThan(23, $overview->risingStar->change);
    }

    #[Test]
    public function theSeasonOverviewNamesTheBestDoublesPair(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        $query = self::getContainer()->get(SeasonOverviewQuery::class);
        self::assertInstanceOf(SeasonOverviewQuery::class, $query);
        self::assertNull($query->forSeason($season)->bestDoubles, 'no doubles yet');
        // The home team wins every doubles; the same pair in either order
        [, $home] = $this->match($season, '2031-10-06 19:30');
        $this->match($season, '2031-10-13 19:30', home: [$home[1], $home[0], $home[2]]);

        $best = $query->forSeason($season)->bestDoubles;

        self::assertSame([2, 0], [$best?->won, $best?->lost]);
        self::assertEqualsCanonicalizing(
            [$home[0]->id->toRfc4122(), $home[1]->id->toRfc4122()],
            array_keys($best->players ?? []),
        );

        // They lose one: 2:1 is the same difference as the 1:0 of their opponents, who have fewer defeats
        [, $winners] = $this->match($season, '2031-10-20 19:30', away: $home);

        $best = $query->forSeason($season)->bestDoubles;

        self::assertSame([1, 0], [$best?->won, $best?->lost]);
        self::assertEqualsCanonicalizing(
            [$winners[0]->id->toRfc4122(), $winners[1]->id->toRfc4122()],
            array_keys($best->players ?? []),
        );
    }

    #[Test]
    public function careerShowsTheSeasonFromStartToEnd(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        [, $home] = $this->match($season, '2031-10-06 19:30');
        ClassificationFactory::createOne([
            'player' => $home[0],
            'season' => $season,
            'value' => 6,
            'validFrom' => new \DateTimeImmutable('2031-08-01'),
        ]);
        ClassificationFactory::createOne([
            'player' => $home[0],
            'season' => $season,
            'value' => 8,
            'validFrom' => new \DateTimeImmutable('2032-01-01'),
        ]);
        $query = self::getContainer()->get(PlayerRatingQuery::class);
        self::assertInstanceOf(PlayerRatingQuery::class, $query);

        $career = $query->seasons($home[0]);

        self::assertCount(1, $career);
        self::assertSame(6, $career[0]->classificationStart, 'played with at the first game');
        self::assertSame(8, $career[0]->classificationEnd);
        self::assertTrue($career[0]->classificationChanged());
        // starts at 960 (C6) and gains only 0.7 against three new players at 600 → C6 (930–989)
        self::assertSame(960, $career[0]->ratingBefore);
        self::assertSame(961, $career[0]->rating);
        self::assertSame(6, $career[0]->eloClassification);
        self::assertSame(930, $career[0]->eloMin);
        self::assertSame(989, $career[0]->eloMax);
    }

    #[Test]
    public function closingFreezesTheRatingsAndClassifiesForTheNextSeason(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        $next = SeasonFactory::new()->forYear(2032)->current()->create();
        [, $home, $away] = $this->match($season, '2031-10-06 19:30');
        ClassificationFactory::createOne(['player' => $home[0], 'season' => $season, 'value' => 1]);
        // the winner of three games against new players: 600 + 22.5 → class 1 stays (D2 starts at 630)
        $closing = $this->closing();

        $count = $closing->close($season, null);

        self::assertNotNull($season->ratingsClosedAt);
        self::assertSame(5, $count, 'the classified player keeps class 1: no new entry for them');
        self::assertSame(623, $this->frozen($home[0], '2032-05-31'));
        self::assertSame(578, $this->frozen($away[0], '2032-05-31'));
        $classified = repository(Classification::class)->findBy(['validFrom' => $next->startsOn]);
        self::assertCount(5, $classified);
        self::assertSame(
            [1],
            array_values(array_unique(array_map(static fn(Classification $c): int => $c->value, $classified))),
        );

        // the next season starts from the frozen ratings
        $this->match($next, '2032-10-04 19:30', home: $home, away: $away);
        self::assertSame(623, $this->day($home[0], '2032-10-04')['rating_before']);
    }

    #[Test]
    public function closingWorksWithThePlayersNotLoaded(): void
    {
        // As on the command line: a fresh entity manager, the players only referenced by id.
        $season = SeasonFactory::new()->forYear(2031)->create();
        SeasonFactory::new()->forYear(2032)->current()->create();
        [, $home] = $this->match($season, '2031-10-06 19:30');
        $this->entityManager()->clear();
        $reloaded = $this->entityManager()->find(Season::class, $season->id);
        self::assertInstanceOf(Season::class, $reloaded);

        $this->closing()->close($reloaded, null);

        self::assertNotNull($reloaded->ratingsClosedAt);
        self::assertSame(623, $this->frozen($home[0], '2032-05-31'));
    }

    #[Test]
    public function closingAPastSeasonNeverChangesItsClassifications(): void
    {
        $old = SeasonFactory::new()->forYear(2031)->create();
        $past = SeasonFactory::new()->forYear(2032)->create();
        SeasonFactory::new()->forYear(2033)->current()->create();
        [, $home] = $this->match($old, '2031-10-06 19:30');
        ClassificationFactory::createOne(['player' => $home[0], 'season' => $past, 'value' => 3]);
        $closing = $this->closing();

        try {
            $closing->close($old, null);
            self::fail('Classified a past season.');
        } catch (RatingImpossible $exception) {
            self::assertSame('past_classifications', $exception->reason);
        }

        // only freezing: the ratings up to its end, but the classification of 2032/33 stays
        $closing->close($old, null, ClosingMode::FreezeOnly);
        self::assertNotNull($old->ratingsClosedAt);
        self::assertSame([3], array_map(static fn(Classification $c): int => $c->value, repository(
            Classification::class,
        )->findBy(['player' => $home[0]])));
        self::assertSame(623, $this->frozen($home[0], '2032-05-31'));

        $this->expectExceptionObject(new RatingImpossible('closed', 'The season is already closed.'));
        $closing->close($old, null, ClosingMode::FreezeOnly);
    }

    #[Test]
    public function regionsShareTheRatingsAndCloseIndependently(): void
    {
        // Zürich ends on 31 May, Bern on 30 June; the same players play in both.
        $bern = RegionFactory::createOne(['slug' => 'be']);
        $zurich = SeasonFactory::new()->forYear(2031)->create();
        $bernSeason = SeasonFactory::new(['region' => $bern])->forYear(2031)->create([
            'startsOn' => new \DateTimeImmutable('2031-09-01'),
            'endsOn' => new \DateTimeImmutable('2032-06-30'),
        ]);
        SeasonFactory::new()->forYear(2032)->current()->create();
        SeasonFactory::new(['region' => $bern])
            ->forYear(2032)
            ->current()
            ->create([
                'startsOn' => new \DateTimeImmutable('2032-09-01'),
            ]);
        [, $home, $away] = $this->match($zurich, '2031-10-06 19:30');
        $this->match($bernSeason, '2032-06-15 19:30', home: $home, away: $away);
        self::assertSame(623, $this->day($home[0], '2032-06-15')['rating_before'], 'one rating across regions');
        $closing = $this->closing();

        // Bern first: frozen up to 30 June, so closing Zürich (31 May) only classifies – from the rating on 31 May.
        $closing->close($bernSeason, null);
        self::assertFalse($closing->canFreeze($zurich));
        $closing->close($zurich, null);

        self::assertNotNull($zurich->ratingsClosedAt);
        self::assertSame(
            1,
            (int) $this->connection()->fetchOne('SELECT count(*) FROM rating_freeze'),
            'Zürich did not freeze again',
        );
        self::assertGreaterThan(623, $this->frozen($home[0], '2032-06-30'), 'the Bern match counts');
        // 623 on 31 May (D1, < 630) in Zürich – Bern's later win does not change the Zürich classification
        $zurichNext = repository(Classification::class)->findBy([
            'player' => $home[0],
            'validFrom' => new \DateTimeImmutable('2032-08-01'),
        ]);
        self::assertSame([1], array_map(static fn(Classification $c): int => $c->value, $zurichNext));
    }

    #[Test]
    public function eloRangesApplyToTheSeasonsOfTheYearInAllRegions(): void
    {
        $zurich = SeasonFactory::new()->forYear(2031)->create();
        $bern = SeasonFactory::new(['region' => RegionFactory::createOne(['slug' => 'be'])])->forYear(2031)->create();
        $later = SeasonFactory::new()->forYear(2032)->create();
        $editor = self::getContainer()->get(EloRangeEditor::class);
        self::assertInstanceOf(EloRangeEditor::class, $editor);
        $tables = self::getContainer()->get(EloRangeTables::class);
        self::assertInstanceOf(EloRangeTables::class, $tables);

        $editor->save(2031, new EloRangeTable([1 => [null, 500], 2 => [700, 750]]));

        self::assertSame(750, $tables->forSeason($zurich)->startingElo(2));
        self::assertSame(750, $tables->forSeason($bern)->startingElo(2));
        self::assertTrue($tables->hasOwn($bern));
        self::assertSame(750, $tables->forSeason($later)->startingElo(2), 'inherited by later years');
        self::assertFalse($tables->hasOwn($later));
    }

    /**
     * A 3:3 league match in which the home team wins every game 3:0.
     *
     * @param ?list<Player> $home
     * @param ?list<Player> $away
     *
     * @return array{TeamMatch, list<Player>, list<Player>}
     */
    private function match(
        Season $season,
        string $at,
        ?int $walkoverGame = null,
        ?array $home = null,
        ?array $away = null,
    ): array {
        $competition = repository(Competition::class)->findOneBy([
            'season' => $season,
        ]) ?? CompetitionFactory::createOne(['season' => $season]);
        $home ??= PlayerFactory::createMany(3);
        $away ??= PlayerFactory::createMany(3);
        $match = new TeamMatch(
            $competition,
            TeamFactory::createOne(['competition' => $competition]),
            TeamFactory::createOne(['competition' => $competition]),
            new \DateTimeImmutable($at),
        );

        foreach (['A', 'B', 'C'] as $index => $position) {
            $match->lineUp(Side::Home, $position, $home[$index]);
        }

        foreach (['X', 'Y', 'Z'] as $index => $position) {
            $match->lineUp(Side::Away, $position, $away[$index]);
        }

        foreach (MatchFormat::League3v3->games() as $definition) {
            $match->recordGame(
                $definition,
                $definition->number === $walkoverGame
                    ? GameResult::walkover(Side::Home, 3)
                    : GameResult::fromSetCount(3, 0, 3),
                $definition->hasFreePlayerChoice()
                    ? [$home[0], $home[1]]
                    : array_map(static fn(string $p): ?Player => $match->lineupPlayer(
                        Side::Home,
                        $p,
                    ), $definition->homePositions),
                $definition->hasFreePlayerChoice()
                    ? [$away[0], $away[1]]
                    : array_map(static fn(string $p): ?Player => $match->lineupPlayer(
                        Side::Away,
                        $p,
                    ), $definition->awayPositions),
            );
        }

        $match->complete();
        $this->entityManager()->persist($match);
        $this->entityManager()->flush();

        return [$match, $home, $away];
    }

    /**
     * @return array{games: int, wins: int, rating_before: int, rating: int}
     */
    private function day(Player $player, string $day): array
    {
        $row = $this->connection()->fetchAssociative('SELECT games, wins, rating_before, rating FROM rating_day WHERE player_id = ? AND day = ?', [
            $player->id->toRfc4122(),
            $day,
        ]);
        self::assertIsArray($row, sprintf('No rating day on %s.', $day));

        return [
            'games' => (int) $row['games'],
            'wins' => (int) $row['wins'],
            'rating_before' => (int) $row['rating_before'],
            'rating' => (int) $row['rating'],
        ];
    }

    /**
     * The player's rating frozen up to the day.
     */
    private function frozen(Player $player, string $day): ?int
    {
        $rating = $this->connection()->fetchOne('SELECT sr.rating FROM starting_rating sr JOIN rating_freeze f ON f.id = sr.freeze_id
            WHERE sr.player_id = ? AND f.frozen_on = ?', [$player->id->toRfc4122(), $day]);

        return false === $rating ? null : (int) $rating;
    }

    private function closing(): SeasonRatingClosing
    {
        $closing = self::getContainer()->get(SeasonRatingClosing::class);
        self::assertInstanceOf(SeasonRatingClosing::class, $closing);

        return $closing;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
