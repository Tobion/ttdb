<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Match\GameResult;
use App\Domain\Match\GameStatus;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\MatchStatus;
use App\Domain\Match\SetScoreParser;
use App\Domain\Match\Side;
use App\Entity\Player;
use App\Entity\TeamMatch;
use App\Factory\CompetitionFactory;
use App\Factory\PlayerFactory;
use App\Factory\TeamFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The format-agnostic match storage (SPEC §2.2): lineup, games with their players and sets.
 */
final class TeamMatchStorageTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function storesCompleteLeagueMatch(): void
    {
        $competition = CompetitionFactory::createOne();
        $match = new TeamMatch(
            $competition,
            TeamFactory::createOne(['competition' => $competition]),
            TeamFactory::createOne(['competition' => $competition]),
            new \DateTimeImmutable('2027-11-06 19:30'),
        );
        $home = PlayerFactory::createMany(4);
        $away = PlayerFactory::createMany(2);

        // Lineup: X is an unknown player; the home doubles uses a doubles-only player (home[3]).
        $positions = ['A' => $home[0], 'B' => $home[1], 'C' => $home[2], 'X' => $away[0], 'Y' => $away[1], 'Z' => null];

        foreach ($positions as $position => $player) {
            $match->lineUp(
                in_array($position, ['A', 'B', 'C'], strict: true) ? Side::Home : Side::Away,
                $position,
                $player,
            );
        }

        foreach (MatchFormat::League3v3->games() as $definition) {
            $result = match ($definition->number) {
                3 => GameResult::walkover(Side::Home, 3),
                5 => GameResult::fromSetCount(1, 3, 3),
                default => GameResult::fromSets(array_map(SetScoreParser::parse(...), ['5', '-9', '10', '7']), 3),
            };
            $match->recordGame(
                $definition,
                $result,
                $definition->hasFreePlayerChoice()
                    ? [$home[0], $home[3]]
                    : self::lineupPlayers($match, Side::Home, $definition->homePositions),
                $definition->hasFreePlayerChoice()
                    ? [$away[1], null]
                    : self::lineupPlayers($match, Side::Away, $definition->awayPositions),
            );
        }

        $match->complete();
        $entityManager = self::entityManager();
        $entityManager->persist($match);
        $entityManager->flush();
        $entityManager->clear();

        $stored = $entityManager->find(TeamMatch::class, $match->id);
        self::assertInstanceOf(TeamMatch::class, $stored);
        self::assertSame(MatchStatus::Played, $stored->status);
        self::assertSame([9, 1], [$stored->homeGames, $stored->awayGames]);
        self::assertCount(10, $stored->games);
        self::assertCount(6, $stored->lineup);
        self::assertNull($stored->lineupPlayer(Side::Away, 'Z'), 'Unknown player');

        $first = $stored->games->first();
        self::assertNotFalse($first);
        self::assertSame('A-X', $first->label);
        self::assertSame(['11:5', '9:11', '12:10', '11:7'], array_map('strval', $first->setScores()));

        $walkover = $stored->games->get(2);
        self::assertNotNull($walkover);
        self::assertSame(GameStatus::Walkover, $walkover->status);
        self::assertSame([3, 0], [$walkover->homeSets, $walkover->awaySets]);
        self::assertNull($walkover->playersOf(Side::Away)[0], 'Z is unknown');

        $doubles = $stored->games->get(6);
        self::assertNotNull($doubles);
        self::assertSame('Doppel', $doubles->label);
        self::assertSame(
            [$home[0]->id->toRfc4122(), $home[3]->id->toRfc4122()],
            array_map(
                static fn(?Player $player): ?string => $player?->id->toRfc4122(),
                $doubles->playersOf(Side::Home),
            ),
        );
        self::assertNull($doubles->playersOf(Side::Away)[1]);

        $setCountOnly = $stored->games->get(4);
        self::assertNotNull($setCountOnly);
        self::assertSame([], $setCountOnly->setScores());
        self::assertSame(Side::Away, $setCountOnly->winner());
    }

    #[Test]
    public function rejectsWrongNumberOfPlayers(): void
    {
        $competition = CompetitionFactory::createOne();
        $match = new TeamMatch($competition, null, null);

        $this->expectException(\InvalidArgumentException::class);

        $match->recordGame(MatchFormat::League3v3->games()[6], GameResult::walkover(Side::Home, 3), [null], [null]);
    }

    #[Test]
    public function storesPositionWithoutPlayer(): void
    {
        $competition = CompetitionFactory::new()->cup()->create();
        $match = new TeamMatch($competition, null, null);
        [$a, $b, $y] = PlayerFactory::createMany(3);
        $match->lineUp(Side::Home, 'A', $a);
        $match->lineUp(Side::Home, 'B', $b);
        $match->lineUp(Side::Away, 'Y', $y);
        $match->lineUp(Side::Away, 'Z', null);
        $match->leavePositionEmpty(Side::Away, 'Z');

        // Cup game 5 is B-Y; game 2 (B-Z) is a walkover because nobody played at Z.
        $games = MatchFormat::Cup2v2->games();
        $match->recordGame($games[1], GameResult::walkover(Side::Home, 3), [$b], []);

        self::assertTrue($match->isPositionEmpty(Side::Away, 'Z'));
        self::assertFalse($match->isPositionEmpty(Side::Away, 'Y'));
        self::assertCount(3, $match->lineup);
        $walkover = $match->games->first();
        self::assertNotFalse($walkover);
        self::assertSame([], $walkover->playersOf(Side::Away));

        $this->expectException(\InvalidArgumentException::class);
        $match->recordGame($games[1], GameResult::walkover(Side::Away, 3), [$b], []);
    }

    #[Test]
    public function rejectsUnknownPosition(): void
    {
        $match = new TeamMatch(CompetitionFactory::new()->cup()->create(), null, null);

        $this->expectException(\InvalidArgumentException::class);

        $match->lineUp(Side::Away, 'X', null);
    }

    /**
     * @param list<string> $positions
     *
     * @return list<Player|null>
     */
    private static function lineupPlayers(TeamMatch $match, Side $side, array $positions): array
    {
        return array_values(array_map(static fn(string $position): ?Player => $match->lineupPlayer(
            $side,
            $position,
        ), $positions));
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
