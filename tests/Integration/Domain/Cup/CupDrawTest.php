<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Cup;

use App\Domain\Cup\CupAdvancement;
use App\Domain\Cup\CupDraw;
use App\Domain\Cup\CupDrawImpossible;
use App\Domain\Match\Forfeit;
use App\Domain\Match\MatchReporter;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Factory\ClassificationFactory;
use App\Repository\TeamMatchRepository;
use App\Story\RandomMatchReports;
use App\Tests\Support\CupFixture;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class CupDrawTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    private CupDraw $draw;
    private CupAdvancement $advancement;
    private EntityManagerInterface $entityManager;
    private CupFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $this->draw = self::service(CupDraw::class);
        $this->advancement = self::service(CupAdvancement::class);
        $this->entityManager = self::service(EntityManagerInterface::class);
        // Team1 … Team6: seeds by points 3, 1, 6, 2, 4, 5
        $this->fixture = new CupFixture([12, 20, 4, 15, 10, 8]);
    }

    #[Test]
    public function seedsByClassificationSum(): void
    {
        $this->draw->seedByPoints($this->fixture->category);
        $this->entityManager->flush();

        self::assertSame(
            [
                'Team2 1' => [1, 20],
                'Team4 1' => [2, 15],
                'Team1 1' => [3, 12],
                'Team5 1' => [4, 10],
                'Team6 1' => [
                    5,
                    8,
                ],
                'Team3 1' => [6, 4],
            ],
            $this->seeds(),
        );
    }

    #[Test]
    public function buildsBracketWithByesForTheTopSeedsAndTheWeakerSeedAtHome(): void
    {
        $this->drawBracket();

        // 6 teams: bracket of 8, seeds 1 and 2 have a bye; 3 rounds
        self::assertNull($this->matchOrNull(1, 0));
        self::assertSame(['Team6 1', 'Team5 1'], $this->teams($this->match(1, 1)), 'seed 5 at home against 4');
        self::assertNull($this->matchOrNull(1, 3));
        self::assertSame(['Team3 1', 'Team1 1'], $this->teams($this->match(1, 2)), 'seed 6 at home against 3');
        self::assertSame(['Team2 1', null], $this->teams($this->match(2, 0)), 'seed 1 advanced by bye');
        self::assertSame(['Team4 1', null], $this->teams($this->match(2, 1)), 'seed 2 (bottom) advanced by bye');
        self::assertSame([null, null], $this->teams($this->match(3, 0)));
        self::assertFalse($this->fixture->category->isBracketPublished());
        self::assertFalse($this->match(1, 1)->isPublic(), 'draft is not public');
    }

    #[Test]
    public function keepsTheClassificationSumAtTheDraw(): void
    {
        $this->drawBracket();
        ClassificationFactory::createOne([
            'player' => $this->fixture->teams[2]->players()[0],
            'season' => $this->fixture->season,
            'value' => 12,
            'validFrom' => $this->fixture->season->startsOn->modify('+1 day'),
        ]);

        self::assertSame(4, $this->fixture->teams[2]->seedPoints);
    }

    #[Test]
    public function rebuildingReplacesTheDraftAndChangedSeedsCount(): void
    {
        $this->drawBracket();
        // The TK swaps seeds 5 and 6
        $this->draw->changeSeeds($this->fixture->category, [
            $this->fixture->teams[5]->id->toRfc4122() => 6,
            $this->fixture->teams[2]->id->toRfc4122() => 5,
        ]);
        $this->entityManager->flush();
        $this->draw->build($this->fixture->category);

        self::assertSame(5, $this->bracketMatches(), 'old draft removed');
        self::assertSame(['Team3 1', 'Team5 1'], $this->teams($this->match(1, 1)));
        self::assertSame(['Team6 1', 'Team1 1'], $this->teams($this->match(1, 2)));
    }

    #[Test]
    public function swapsHomeAndAway(): void
    {
        $this->drawBracket();
        $this->draw->swapHomeAway($this->match(1, 1));
        $this->entityManager->flush();

        self::assertSame(['Team5 1', 'Team6 1'], $this->teams($this->match(1, 1)));
    }

    #[Test]
    public function publishedBracketCannotBeRebuilt(): void
    {
        $this->drawBracket();
        $this->draw->publish($this->fixture->category);
        $this->entityManager->flush();

        self::assertTrue($this->match(1, 1)->isPublic());
        $this->expectException(CupDrawImpossible::class);
        $this->draw->build($this->fixture->category);
    }

    #[Test]
    public function reportMovesTheWinnerOnWithTheWeakerSeedAtHome(): void
    {
        $this->drawBracket();
        $match = $this->match(1, 1);
        $reporter = self::service(MatchReporter::class);

        self::assertTrue($reporter->enter($match, RandomMatchReports::random($match), null));
        $this->entityManager->flush();

        $winner = CupAdvancement::winner($match);
        self::assertInstanceOf(Team::class, $winner);
        self::assertSame([$winner->name, 'Team2 1'], $this->teams($this->match(2, 0)));
    }

    #[Test]
    public function forfeitAdvancesTheOpponentAndACorrectionReplacesIt(): void
    {
        $this->drawBracket();
        $match = $this->match(1, 2);

        $match->forfeit(Forfeit::Home);
        self::assertTrue($this->advancement->afterResultChange($match));
        self::assertSame(['Team1 1', 'Team4 1'], $this->teams($this->match(2, 1)), 'seed 3 at home against 2');

        $match->forfeit(Forfeit::Away);
        self::assertTrue($this->advancement->afterResultChange($match));
        self::assertSame(['Team3 1', 'Team4 1'], $this->teams($this->match(2, 1)), 'replaced');

        $match->removeResult();
        self::assertTrue($this->advancement->afterResultChange($match));
        self::assertSame(['Team4 1', null], $this->teams($this->match(2, 1)), 'removed result: open again');
    }

    #[Test]
    public function correctionLeavesAPlayedNextMatchUnchanged(): void
    {
        $this->drawBracket();
        $match = $this->match(1, 2);
        $match->forfeit(Forfeit::Home);
        $this->advancement->afterResultChange($match);
        $next = $this->match(2, 1);
        $next->forfeit(Forfeit::Away);
        $this->entityManager->flush();

        $match->forfeit(Forfeit::Away);

        self::assertFalse($this->advancement->afterResultChange($match));
        self::assertSame(['Team1 1', 'Team4 1'], $this->teams($next));
    }

    private function drawBracket(): void
    {
        $this->draw->seedByPoints($this->fixture->category);
        $this->entityManager->flush();
        $this->draw->build($this->fixture->category);
    }

    private function match(int $round, int $slot): TeamMatch
    {
        $match = $this->matchOrNull($round, $slot);
        self::assertInstanceOf(TeamMatch::class, $match);

        return $match;
    }

    private function matchOrNull(int $round, int $slot): ?TeamMatch
    {
        return self::service(TeamMatchRepository::class)
            ->findOneBy([
                'category' => $this->fixture->category,
                'cupRound' => $round,
                'bracketSlot' => $slot,
            ]);
    }

    /**
     * @return array{?string, ?string} home and away team names
     */
    private function teams(TeamMatch $match): array
    {
        return [$match->homeTeam?->name, $match->awayTeam?->name];
    }

    private function bracketMatches(): int
    {
        return self::service(TeamMatchRepository::class)->count(['category' => $this->fixture->category]);
    }

    /**
     * @return array<string, array{?int, ?int}> seed and seed points by team name, by seed
     */
    private function seeds(): array
    {
        $teams = $this->fixture->teams;
        usort($teams, static fn(Team $a, Team $b): int => ($a->seed ?? 0) <=> ($b->seed ?? 0));
        $seeds = [];

        foreach ($teams as $team) {
            $seeds[$team->name] = [$team->seed, $team->seedPoints];
        }

        return $seeds;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private static function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }
}
