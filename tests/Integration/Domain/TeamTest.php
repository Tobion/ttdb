<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain;

use App\Domain\Team\TeamCreator;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PlayerFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

final class TeamTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function numbersTeamsPerClubAndCompetition(): void
    {
        $league = CompetitionFactory::createOne();
        $cup = CompetitionFactory::new()->cup()->create(['season' => $league->season]);
        $club = ClubFactory::createOne(['slug' => 'swiss-life', 'shortName' => 'Swiss Life']);
        $creator = self::creator();

        $first = $creator->create($league, $club);
        self::flush();
        $second = $creator->create($league, $club);
        $cupTeam = $creator->create($cup, $club);

        self::assertSame('Swiss Life 1', $first->name);
        self::assertSame(['swiss-life-2', 2], [$second->slug, $second->number]);
        self::assertSame(1, $cupTeam->number, 'Numbers are per competition.');
    }

    #[Test]
    public function leagueTeamsHaveAtMostThreeRegularPlayers(): void
    {
        $team = self::creator()->create(CompetitionFactory::createOne(), ClubFactory::createOne());
        $players = PlayerFactory::createMany(4);

        $team->replacePlayers([$players[2], $players[0], $players[1]]);
        self::assertSame([$players[2], $players[0], $players[1]], $team->players());

        $this->expectException(\InvalidArgumentException::class);
        $team->replacePlayers($players);
    }

    #[Test]
    public function cupTeamsHaveTwoPlayersAndNoGroup(): void
    {
        $cup = CompetitionFactory::new()->cup()->create();
        $team = self::creator()->create($cup, ClubFactory::createOne());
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
        $team = self::creator()->create($league, ClubFactory::createOne());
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
        $entityManager = self::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        self::assertInstanceOf(\Doctrine\ORM\EntityManagerInterface::class, $entityManager);
        $entityManager->flush();
    }
}
