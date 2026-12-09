<?php

declare(strict_types=1);

namespace App\Tests\Integration\Query;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Domain\Match\SetScoreParser;
use App\Domain\Match\Side;
use App\Factory\ClassificationFactory;
use App\Query\PlayerGameRow;
use App\Query\PlayerSeasonQuery;
use App\Tests\Functional\Match\MatchFixture;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;

final class PlayerSeasonQueryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    #[Test]
    public function listsGamesFromThePlayersPointOfViewAndCountsTheRecord(): void
    {
        self::mockTime('2027-11-01');
        $fixture = new MatchFixture();
        $season = $fixture->match->competition->season;
        $x = $fixture->away[0];
        // Opponent A is reclassified after the match (07.09.): the list shows the classification at the
        // match date (5), not the current one (9).
        ClassificationFactory::createOne([
            'player' => $fixture->home[0],
            'season' => $season,
            'value' => 9,
            'validFrom' => new \DateTimeImmutable('2027-10-01'),
        ]);

        $games = [];

        foreach (MatchFormat::League3v3->games() as $definition) {
            $games[$definition->number] = match ($definition->number) {
                // Games of X (an away player): A-X (1) won with ball points, B-X (4) lost, doubles (7) won,
                // C-X (9) lost by walkover.
                1 => GameResult::fromSets(array_map(SetScoreParser::parse(...), ['-5', '-9', '8', '-7']), 3),
                9 => GameResult::walkover(Side::Home, 3),
                7 => GameResult::fromSetCount(1, 3, 3),
                default => GameResult::fromSetCount(3, 1, 3),
            };
        }

        $reporter = self::getContainer()->get(MatchReporter::class);
        \assert($reporter instanceof MatchReporter, description: 'match reporter service');
        $lineup = array_combine(['A', 'B', 'C', 'X', 'Y', 'Z'], [...$fixture->home, ...$fixture->away]);
        flush_after(static fn() => $reporter->enter(
            $fixture->match,
            new MatchReport(
                $lineup,
                ['home' => [$fixture->home[0], $fixture->home[1]], 'away' => [$x, $fixture->away[1]]],
                $games,
            ),
            null,
        ));

        $query = self::getContainer()->get(PlayerSeasonQuery::class);
        \assert($query instanceof PlayerSeasonQuery, description: 'player season query service');
        $stats = $query->forSeason($x, $season, $query->seasonsOf($x));

        self::assertSame(
            [
                'A-X won 3:1 [11:5, 11:9, 8:11, 11:7] vs Spieler, Heim1 (5)',
                'B-X lost 1:3 [] vs Spieler, Heim2 (5)',
                'Doppel won 3:1 [] with Spieler, Gast2 vs Spieler, Heim1 (5) / Spieler, Heim2 (5)',
                'C-X walkover 0:3 [] vs Spieler, Heim3 (5)',
            ],
            array_map(static fn(PlayerGameRow $row): string => sprintf(
                '%s %s %s [%s]%s vs %s',
                $row->game->label,
                self::outcome($row),
                $row->sets,
                implode(', ', $row->setScores),
                null === $row->partner ? '' : ' with ' . $row->partner->person->sortName,
                implode(' / ', array_map(static fn(array $opponent): string => sprintf(
                    '%s (%s)',
                    $opponent['player']?->person->sortName,
                    $opponent['classification'],
                ), $row->opponents)),
            ), $stats->games),
        );

        $total = $stats->total();
        self::assertSame(
            [1, 1, 1, 0],
            [$total->singlesWon, $total->singlesLost, $total->doublesWon, $total->doublesLost],
            'The walkover is listed but not counted.',
        );
        self::assertSame(50, $total->singlesWinRate());
        // The opponents' classification at the match date (the walkover's opponent left out).
        self::assertSame(5.0, $total->singlesOpponentAverage());
        self::assertSame(5.0, $total->doublesOpponentAverage());
        self::assertSame(5, $stats->classification?->value);
        self::assertSame(
            [['Gast 1', true, 1]],
            array_map(static fn(array $team): array => [
                $team['team']->name,
                $team['regular'],
                $team['matches'],
            ], $stats->teams),
        );
        self::assertSame(['2027/28'], array_map(static fn($season): string => $season->name, $stats->seasons));
    }

    private static function outcome(PlayerGameRow $row): string
    {
        if ($row->isWalkover()) {
            return 'walkover';
        }

        return $row->won ? 'won' : 'lost';
    }
}
