<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Team\TeamCreator;
use App\Domain\Team\TeamNumberTaken;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PlayerFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class TeamTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function clubChoosesTheTeamNumber(): void
    {
        $league = CompetitionFactory::createOne();
        $club = ClubFactory::createOne(['slug' => 'swiss-life', 'shortName' => 'Swiss Life']);
        $creator = self::creator();

        // The second-strongest team may be entered first.
        $second = $creator->create($league, $club, 2);
        self::flush();
        self::assertSame(3, $creator->nextNumber($league, $club), 'Proposal after the highest number');
        $first = $creator->create($league, $club, 1);
        self::flush();

        self::assertSame(['Swiss Life 2', 'swiss-life-2'], [$second->name, $second->slug]);
        self::assertSame(['Swiss Life 1', 'swiss-life-1'], [$first->name, $first->slug]);
        self::assertSame(1, $creator->nextNumber(CompetitionFactory::new()->cup()->create(), $club), 'Per competition');
    }

    #[Test]
    public function numberMustBeFree(): void
    {
        $league = CompetitionFactory::createOne();
        $club = ClubFactory::createOne();
        self::creator()->create($league, $club, 1);
        self::flush();

        $this->expectException(TeamNumberTaken::class);

        self::creator()->create($league, $club, 1);
    }

    #[Test]
    public function renumberingMovesTheSlug(): void
    {
        $league = CompetitionFactory::createOne();
        $club = ClubFactory::createOne(['slug' => 'muster']);
        $creator = self::creator();
        $team = $creator->create($league, $club, 1);
        $other = $creator->create($league, $club, 2);
        self::flush();

        $creator->renumber($team, 3);
        self::flush();
        self::assertSame(['muster-3', 3], [$team->slug, $team->number]);

        $this->expectException(TeamNumberTaken::class);
        $creator->renumber($other, 3);
    }

    #[Test]
    public function leagueTeamsHaveAtMostThreeRegularPlayers(): void
    {
        $team = self::creator()->create(CompetitionFactory::createOne(), ClubFactory::createOne(), 1);
        $players = PlayerFactory::createMany(4);

        $team->replacePlayers([$players[2], $players[0], $players[1]]);
        self::assertSame([$players[2], $players[0], $players[1]], $team->players());

        $this->expectException(\InvalidArgumentException::class);
        $team->replacePlayers($players);
    }

    #[Test]
    public function cupTeamsHaveNoGroup(): void
    {
        $cup = CompetitionFactory::new()->cup()->create();
        $team = self::creator()->create($cup, ClubFactory::createOne(), 1);
        $category = CategoryFactory::createOne(['competition' => $cup]);

        $team->assignTo($category, null);
        self::assertSame($category, $team->category);

        $this->expectException(\InvalidArgumentException::class);
        $team->assignTo($category, MatchGroupFactory::createOne(['category' => $category]));
    }

    #[Test]
    public function groupMustBelongToTheCategory(): void
    {
        $league = CompetitionFactory::createOne();
        $team = self::creator()->create($league, ClubFactory::createOne(), 1);
        $categoryA = CategoryFactory::createOne(['competition' => $league]);
        $categoryB = CategoryFactory::createOne(['competition' => $league]);

        $this->expectException(\InvalidArgumentException::class);
        $team->assignTo($categoryA, MatchGroupFactory::createOne(['category' => $categoryB]));
    }

    private static function creator(): TeamCreator
    {
        $creator = self::getContainer()->get(TeamCreator::class);
        self::assertInstanceOf(TeamCreator::class, $creator);

        return $creator;
    }

    private static function flush(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->flush();
    }
}
