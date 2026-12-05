<?php

declare(strict_types=1);

namespace App\Tests\Integration\Query;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchReport;
use App\Domain\Match\MatchReporter;
use App\Domain\Match\Side;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Query\DoublesPairRow;
use App\Query\PlayerUsageQuery;
use App\Query\PlayerUsageRow;
use App\Tests\Functional\Match\MatchFixture;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\save;

final class PlayerUsageQueryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function listsRegularPlayersSubstitutesAndDoublesPairs(): void
    {
        $fixture = new MatchFixture();
        $team = $fixture->match->homeTeam;
        $opponent = $fixture->match->awayTeam;
        \assert($team instanceof Team && $opponent instanceof Team, description: 'both teams are set');
        [$h1, $h2] = $fixture->home;
        $substitute = PlayerFactory::createOne(['person' => PersonFactory::new([
            'firstName' => 'Ersatz',
            'lastName' => 'Spieler',
        ])]);

        // Home match: the substitute plays at C, loses C-Z (3), wins C-X (9); C-Y (6) is a walkover
        // and does not count. Doubles h2 + h1 won.
        self::report(
            $fixture->match,
            [
                'A' => $h1,
                'B' => $h2,
                'C' => $substitute,
                'X' => $fixture->away[0],
                'Y' => $fixture->away[1],
                'Z' => $fixture->away[2],
            ],
            ['home' => [$h2, $h1], 'away' => [$fixture->away[0], $fixture->away[1]]],
            static fn(int $game): GameResult => match ($game) {
                3 => GameResult::fromSetCount(1, 3, 3),
                6 => GameResult::walkover(Side::Home, 3),
                default => GameResult::fromSetCount(3, 1, 3),
            },
        );

        // Away match: the team plays as guest with h1 (X), h2 (Y) and an unknown player (Z) and loses
        // everything, including the doubles h1 + h2.
        $return = new TeamMatch($team->competition, $opponent, $team, new \DateTimeImmutable('2027-09-21 20:00'));
        \assert(null !== $fixture->match->group, description: 'league match');
        $return->placeInGroup($fixture->match->group);
        save($return);
        self::report(
            $return,
            [
                'A' => $fixture->away[0],
                'B' => $fixture->away[1],
                'C' => $fixture->away[2],
                'X' => $h1,
                'Y' => $h2,
                'Z' => null,
            ],
            ['home' => [$fixture->away[0], $fixture->away[1]], 'away' => [$h1, $h2]],
            static fn(): GameResult => GameResult::fromSetCount(3, 0, 3),
        );

        $usage = self::query()->forTeam($team);

        self::assertSame(
            [
                'Spieler, Heim1: regular 2 3:3',
                'Spieler, Heim2: regular 2 3:3',
                'Spieler, Heim3: regular 0 0:0',
                'Spieler, Ersatz: substitute 1 1:1',
            ],
            array_map(static fn(PlayerUsageRow $row): string => sprintf(
                '%s: %s %d %d:%d',
                $row->player->person->sortName,
                $row->regular ? 'regular' : 'substitute',
                $row->matches,
                $row->singlesWon,
                $row->singlesLost,
            ), $usage->players),
        );
        self::assertSame(
            ['Spieler, Heim1 / Spieler, Heim2: 2 1:1'],
            array_map(static fn(DoublesPairRow $pair): string => sprintf(
                '%s: %d %d:%d',
                $pair->label(),
                $pair->played,
                $pair->won,
                $pair->lost,
            ), $usage->doubles),
            'The same pair regardless of the order of the two players; the unknown player is left out.',
        );
    }

    /**
     * @param array<string, Player|null> $lineup
     * @param array{home: list<Player|null>, away: list<Player|null>} $doubles
     * @param \Closure(int): GameResult $result game number => result
     */
    private static function report(TeamMatch $match, array $lineup, array $doubles, \Closure $result): void
    {
        $games = [];

        foreach (MatchFormat::League3v3->games() as $definition) {
            $games[$definition->number] = $result($definition->number);
        }

        $reporter = self::getContainer()->get(MatchReporter::class);
        \assert($reporter instanceof MatchReporter, description: 'match reporter service');
        flush_after(static fn() => $reporter->enter($match, new MatchReport($lineup, $doubles, $games), null));
    }

    private static function query(): PlayerUsageQuery
    {
        $query = self::getContainer()->get(PlayerUsageQuery::class);
        \assert($query instanceof PlayerUsageQuery, description: 'player usage query service');

        return $query;
    }
}
