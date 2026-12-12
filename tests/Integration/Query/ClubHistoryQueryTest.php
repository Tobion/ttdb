<?php

declare(strict_types=1);

namespace App\Tests\Integration\Query;

use App\Domain\Match\Forfeit;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Factory\CategoryFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Query\ClubHistoryQuery;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The club history: league teams per season with rank and promotion, titles of league and cup.
 */
final class ClubHistoryQueryTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    #[Test]
    public function seasonsWithRanksMovesAndTitles(): void
    {
        $alpha = ClubFactory::createOne(['shortName' => 'Alpha', 'slug' => 'alpha']);
        $beta = ClubFactory::createOne(['shortName' => 'Beta', 'slug' => 'beta']);
        $old = SeasonFactory::new()->forYear(2025)->create();
        $new = SeasonFactory::new()->forYear(2026)->current()->create();

        // 2025/26: Alpha 1 wins category B (all matches played) and moves up; Alpha 2 in C (not played)
        $league = CompetitionFactory::createOne(['season' => $old]);
        $alpha1 = $this->team($league, $alpha, 1, 'B', 2);
        $beta1 = $this->team($league, $beta, 1, 'B', 2, $alpha1);
        $this->team($league, $alpha, 2, 'C', 3);
        $this->decided($league, $alpha1, $beta1, Forfeit::Away);

        // 2026/27: Alpha 1 in category A
        $this->team(CompetitionFactory::createOne(['season' => $new]), $alpha, 1, 'A', 1);

        // The 2025/26 cup final won by Alpha
        $cup = CompetitionFactory::new()->cup()->create(['season' => $old]);
        $cupCategory = CategoryFactory::createOne(['competition' => $cup, 'name' => 'Kategorie A']);
        $final = new TeamMatch(
            $cup,
            TeamFactory::createOne(['competition' => $cup, 'club' => $alpha, 'number' => 5, 'slug' => 'alpha-5']),
            TeamFactory::createOne(['competition' => $cup, 'club' => $beta, 'number' => 5, 'slug' => 'beta-5']),
        );
        $final->placeInBracket($cupCategory, 1, 0);
        $final->forfeit(Forfeit::Away);
        $this->entityManager()->persist($final);
        $this->entityManager()->flush();

        $history = $this->query()->forClub($alpha);

        self::assertSame([1, 2], $history->numbers());
        self::assertSame(['up' => 1, 'down' => 0], $history->moves());
        self::assertCount(2, $history->seasons);
        [$newest, $oldest] = $history->seasons;
        self::assertSame('2026/27', $newest['season']->name);
        self::assertSame('A', $newest['teams'][1][0]->category);
        self::assertNull($newest['teams'][1][0]->move, 'no next season yet');
        self::assertSame('B', $oldest['teams'][1][0]->category);
        self::assertSame(1, $oldest['teams'][1][0]->rank);
        self::assertSame('up', $oldest['teams'][1][0]->move);
        self::assertNull($oldest['teams'][2][0]->rank, 'not played');
        self::assertNull($oldest['teams'][2][0]->move, 'no team 2 in the next season');
        self::assertSame(
            [
                ['competition' => 'league', 'category' => 'B', 'regional' => false, 'seasons' => ['2025/26']],
                ['competition' => 'cup', 'category' => 'A', 'regional' => false, 'seasons' => ['2025/26']],
            ],
            $history->titles,
        );
    }

    private function team(
        Competition $league,
        Club $club,
        int $number,
        string $category,
        int $sort,
        ?Team $groupOf = null,
    ): Team {
        $team = TeamFactory::createOne([
            'competition' => $league,
            'club' => $club,
            'number' => $number,
            'slug' => sprintf('%s-%d-%s', $club->slug, $number, $league->season->slug),
        ]);

        if (null !== $groupOf) {
            $team->assignTo($groupOf->category, $groupOf->group);
            $this->entityManager()->flush();

            return $team;
        }

        $categoryEntity = CategoryFactory::createOne([
            'competition' => $league,
            'name' => 'Kategorie ' . $category,
            'sort' => $sort,
        ]);
        $team->assignTo($categoryEntity, MatchGroupFactory::createOne([
            'category' => $categoryEntity,
            'name' => 'Gruppe ' . $category . '1',
        ]));
        $this->entityManager()->flush();

        return $team;
    }

    private function decided(Competition $league, Team $home, Team $away, Forfeit $forfeit): void
    {
        $match = new TeamMatch($league, $home, $away, $league->season->startsOn->modify('+2 months'));
        $group = $home->group;
        self::assertNotNull($group);
        $match->placeInGroup($group);
        $match->forfeit($forfeit);
        $this->entityManager()->persist($match);
        $this->entityManager()->flush();
    }

    private function query(): ClubHistoryQuery
    {
        $query = self::getContainer()->get(ClubHistoryQuery::class);
        self::assertInstanceOf(ClubHistoryQuery::class, $query);

        return $query;
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
