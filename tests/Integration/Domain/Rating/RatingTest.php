<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Rating;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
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
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * The Elo rating with the database (SPEC §2.5): recalculated when results and classifications are saved, and
 * frozen when a season is closed.
 */
final class RatingTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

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
                $season,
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
    public function closingFreezesTheRatingsAndClassifiesForTheNextSeason(): void
    {
        $season = SeasonFactory::new()->forYear(2031)->create();
        $next = SeasonFactory::new()->forYear(2032)->current()->create();
        [, $home, $away] = $this->match($season, '2031-10-06 19:30');
        ClassificationFactory::createOne(['player' => $home[0], 'season' => $season, 'value' => 1]);
        // the winner of three games against new players: 600 + 22.5 → class 1 stays (D2 starts at 630)
        $closing = $this->closing();

        $count = $closing->close($season, null);

        self::assertNotNull($season->ratingsFrozenAt);
        self::assertSame(6, $count, 'no classification in the next season yet: all six players');
        $starting = $this->connection()->fetchAllKeyValue('SELECT player_id, rating FROM starting_rating WHERE season_id = ?', [$next->id->toRfc4122()]);
        self::assertSame(623, $starting[$home[0]->id->toRfc4122()]);
        self::assertSame(578, $starting[$away[0]->id->toRfc4122()]);
        $classified = repository(Classification::class)->findBy(['season' => $next]);
        self::assertCount(6, $classified);
        self::assertSame(
            [1],
            array_values(array_unique(array_map(static fn(Classification $c): int => $c->value, $classified))),
        );

        // the next season starts from the frozen ratings
        $this->match($next, '2032-10-04 19:30', home: $home, away: $away);
        self::assertSame(623, $this->day($home[0], '2032-10-04')['rating_before']);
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

        // only freezing: the starting ratings of 2032/33, but its classification stays
        $closing->freeze($old);
        self::assertNotNull($old->ratingsFrozenAt);
        self::assertSame([3], array_map(static fn(Classification $c): int => $c->value, repository(
            Classification::class,
        )->findBy(['season' => $past])));
        self::assertSame(
            6,
            (int) $this->connection()->fetchOne('SELECT count(*) FROM starting_rating WHERE season_id = ?', [$past->id->toRfc4122()]),
        );

        $this->expectExceptionObject(new RatingImpossible('closed', 'The season is already closed.'));
        $closing->freeze($old);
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
