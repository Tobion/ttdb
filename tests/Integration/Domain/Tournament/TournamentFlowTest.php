<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\Tournament;

use App\Domain\Match\GameResult;
use App\Domain\Tournament\CategoryAssigner;
use App\Domain\Tournament\CategoryAssignment;
use App\Domain\Tournament\CumulativeStanding;
use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\GameOrder;
use App\Domain\Tournament\GroupGameOrder;
use App\Domain\Tournament\GroupResults;
use App\Domain\Tournament\TournamentDraw;
use App\Domain\Tournament\TournamentImpossible;
use App\Domain\Tournament\TournamentRegistration;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\Category;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;
use App\Tests\Support\TournamentFixture;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

#[ResetDatabase]
final class TournamentFlowTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private TournamentFixture $fixture;

    #[\Override]
    protected function setUp(): void
    {
        self::mockTime('2027-09-01 10:00');
        self::bootKernel();
        // 14 players of category 1 over 4 clubs, two of category 2, one without classification
        $this->fixture = new TournamentFixture([
            'Alpha' => [9, 8, 7, 5],
            'Beta' => [9, 7, 6, 5],
            'Gamma' => [8, 6, 6, 5],
            'Delta' => [7, 5, 4, 3, null],
        ]);
    }

    #[Test]
    public function registrationAssignsCategoriesByClassification(): void
    {
        $this->registerAll();

        self::assertSame('Kategorie 1', $this->entry('Alpha 1')->category?->name);
        self::assertSame('Kategorie 2', $this->entry('Delta 3')->category?->name);
        self::assertSame('Kategorie 2', $this->entry('Delta 4')->category?->name);
        self::assertNull($this->entry('Delta 5')->category, 'no classification: unassigned');

        // The TK places Delta 3 in category 1 by hand and narrows category 2: the button keeps the hand placement
        $assigner = $this->service(CategoryAssigner::class);
        $assigner->moveByHand($this->entry('Delta 3'), $this->fixture->categories[1]);
        $this->fixture->categories[2]->changeClassificationRange(4, 4);
        $this->fixture->categories[3]->changeClassificationRange(1, 3);
        $assigner->assignAll($this->fixture->tournament);

        self::assertSame('Kategorie 1', $this->entry('Delta 3')->category?->name);
        self::assertSame(CategoryAssignment::Manual, $this->entry('Delta 3')->categoryAssignment);
        self::assertSame(
            'Kategorie 3',
            $this->entry('Delta 4')->category?->name,
            'classification 3 moved by the button',
        );
        $assigner->resetToAutomatic($this->entry('Delta 3'));
        self::assertSame('Kategorie 2', $this->entry('Delta 3')->category?->name, 'classification 4: back by range');
        self::assertSame(CategoryAssignment::Automatic, $this->entry('Delta 3')->categoryAssignment);
    }

    #[Test]
    public function registrationClosesWithTheDeadline(): void
    {
        $this->fixture->tournament->changeTournamentSettings(
            \App\Domain\Tournament\TournamentRule::SffsRanking,
            new \DateTimeImmutable('2027-08-31'),
        );

        $this->expectException(TournamentImpossible::class);
        $this->service(TournamentRegistration::class)->register(
            $this->fixture->tournament,
            $this->fixture->clubs['Alpha'],
            [$this->fixture->players['Alpha 1']],
            $this->fixture->admins['Alpha'],
        );
    }

    #[Test]
    public function roundsAreDrawnBalancedScoredAndQualifyTheBestSixForTheFinal(): void
    {
        $this->registerAll();
        $category = $this->fixture->categories[1];
        $draw = $this->service(TournamentDraw::class);

        // Round 1: 14 players → 5, 5, 4 by classification in a zig-zag
        $draw->propose($this->fixture->rounds[1], $category);
        $round1 = $this->roundGroups(1);
        self::assertSame([5, 5, 4], array_map(static fn(TournamentGroup $g): int => $g->entries->count(), $round1));
        self::assertTrue($this->service(CategoryAssigner::class)->isDrawn($this->fixture->tournament));

        $this->publish($this->fixture->rounds[1], $category);
        $this->flush();

        foreach ($round1 as $group) {
            // the player at the lower position always wins 3:1
            $this->playAll($group);
        }

        $this->flush();
        $scoring = $this->service(TournamentScoring::class);
        $table = $scoring->groupTable($round1[0]);
        self::assertSame([6, 5, 4, 3, 2], array_map(static fn($s): int => $s->points, $table));

        // Round 2: earlier opponents are not put together where the balance allows
        $draw->propose($this->fixture->rounds[2], $category);
        $met = 0;

        foreach ($this->roundGroups(2) as $group) {
            $ids = array_map(static fn($m): string => $m->entry->id->toRfc4122(), $group->entries->toArray());

            foreach ($round1 as $earlier) {
                $earlierIds = array_map(
                    static fn($m): string => $m->entry->id->toRfc4122(),
                    $earlier->entries->toArray(),
                );
                $met += max(0, count(array_intersect($ids, $earlierIds)) - 1);
            }
        }

        // 14 players in groups of 5, 5, 4 out of three round-1 groups: at least 2 + 2 + 1 repeat pairings
        self::assertSame(5, $met, 'the fewest possible repeat pairings');

        // Final: the 6 best of the cumulative ranking (3 winners with 6, 3 runners-up with 5 points)
        $draw->propose($this->fixture->rounds[4], $category);
        $final = $this->roundGroups(4);
        self::assertCount(1, $final);
        self::assertSame('Final', $final[0]->name);
        self::assertSame(6, $final[0]->entries->count());
        $qualified = array_filter(
            $scoring->standings($this->fixture->tournament, $category),
            static fn(CumulativeStanding $s): bool => $s->qualified,
        );
        self::assertCount(6, $qualified);
    }

    #[Test]
    public function aGroupNeedsADateToBePublishedAndKeepsIt(): void
    {
        $this->registerAll();
        $round = $this->fixture->rounds[1];
        $category = $this->fixture->categories[1];
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($round, $category);
        $groups = $this->roundGroups(1);

        foreach (array_slice($groups, offset: 1) as $group) {
            $draw->schedule($group, $round->weekFrom->setTime(19, 30), null, null);
        }

        try {
            $draw->publish($round, $category);
            self::fail('Published with an undated group.');
        } catch (TournamentImpossible $exception) {
            self::assertSame('undated', $exception->reason);
        }

        self::assertFalse($groups[1]->isPublished(), 'nothing published');

        $this->publish($round, $category);
        $this->flush();
        $this->expectException(TournamentImpossible::class);
        $draw->schedule($groups[0], null, null, null);
    }

    #[Test]
    public function aDraftGroupCanBeDeletedWhenFewerPlayersAreAvailable(): void
    {
        $this->registerAll();
        $round = $this->fixture->rounds[1];
        $category = $this->fixture->categories[1];
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($round, $category);
        [$first, $second, $third] = $this->roundGroups(1);
        $players = array_map(static fn($m): TournamentEntry => $m->entry, $second->byPosition());
        $draw->schedule($second, $round->weekFrom->setTime(19, 30), null, $players[0]);
        $this->flush();

        $draw->deleteGroup($second);
        $this->flush();

        $groups = $this->roundGroups(1);
        self::assertSame([$first, $third], $groups);
        self::assertSame(
            ['Gruppe 1', 'Gruppe 2'],
            array_map(static fn(TournamentGroup $g): string => $g->name, $groups),
            'numbered without a gap',
        );

        // Its players are still registered and can be placed in the remaining groups
        $size = $first->entries->count();
        $draw->move($players[0], $first);
        $this->publish($round, $category);
        $this->flush();
        self::assertSame($size + 1, $first->entries->count());

        $this->expectException(TournamentImpossible::class);
        $draw->deleteGroup($first);
    }

    #[Test]
    public function groupsAreRenamedByTheTkAndSortedByNumber(): void
    {
        $this->registerAll();
        $round = $this->fixture->rounds[1];
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($round, $this->fixture->categories[1]);
        [$first, $second, $third] = $this->roundGroups(1);
        $draw->rename($second, ' Gruppe Süd ');
        $draw->deleteGroup($first);
        $this->flush();

        self::assertSame(
            ['Gruppe 1', 'Gruppe Süd'],
            array_map(static fn(TournamentGroup $g): string => $g->name, $this->roundGroups(1)),
            'only the numbered groups are renumbered',
        );

        $draw->rename($second, 'Gruppe 10');
        $draw->rename($third, 'Gruppe 2');
        $this->flush();
        self::assertSame([$third, $second], $this->roundGroups(1));

        $this->expectException(TournamentImpossible::class);
        $draw->rename($third, str_repeat('x', times: 51));
    }

    #[Test]
    public function theGamesOfAGroupStartWithTheSameClubInPassesEveryonePlaysIn(): void
    {
        $this->registerAll();
        $round = $this->fixture->rounds[1];
        $category = $this->fixture->categories[1];
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($round, $category);
        $groups = $this->roundGroups(1);

        // The TK puts all Alpha players (9, 8, 7, 5) into the first group: the positions follow the strength.
        foreach (['Alpha 4', 'Alpha 3', 'Alpha 2', 'Alpha 1'] as $name) {
            $draw->move($this->entry($name), $groups[0]);
        }

        $this->flush();
        $this->service(EntityManagerInterface::class)->clear();
        $group = $this->roundGroups(1)[0];
        $players = array_map(static fn($m): string => $m->entry->player->person->lastName, $group->byPosition());
        $alphas = array_filter($players, static fn(string $club): bool => 'Alpha' === $club);
        self::assertSame(
            ['Alpha 1', 'Alpha 2', 'Alpha 3', 'Alpha 4'],
            array_values(array_map(
                static fn($m): string => (
                    $m->entry->player->person->lastName . ' ' . $m->entry->player->person->firstName
                ),
                array_filter(
                    $group->byPosition(),
                    static fn($m): bool => 'Alpha' === $m->entry->player->person->lastName,
                ),
            )),
        );

        $alphaGames = array_map(static fn(array $pass): int => count(array_filter(
            $pass,
            static fn(array $game): bool => (
                'Alpha' === $game[1]->player->person->lastName
                && 'Alpha' === $game[2]->player->person->lastName
            ),
        )), $this->service(GroupGameOrder::class)->passes($group));
        self::assertCount(4, $alphas);
        // Four players can't play their six games in fewer than three passes; the others play alongside.
        self::assertSame([2, 2, 2, 0, 0, 0, 0], $alphaGames, 'the Alpha games as early as possible');
    }

    #[Test]
    public function annulledPlayerScoresNothing(): void
    {
        $this->registerAll();
        $category = $this->fixture->categories[1];
        $draw = $this->service(TournamentDraw::class);
        $draw->propose($this->fixture->rounds[1], $category);
        $this->publish($this->fixture->rounds[1], $category);
        $this->flush();
        $group = $this->roundGroups(1)[0];
        $excused = $group->atPosition(1)->id->toRfc4122();

        GroupResults::record($group, $this->results($group), [$excused => EntryStatus::Excused]);
        $this->flush();

        $table = $this->service(TournamentScoring::class)->groupTable($group);
        $last = $table[count($table) - 1];
        self::assertSame($excused, $last->entry);
        self::assertNull($last->rank);
        self::assertSame(0, $last->points);
        self::assertSame(6, $table[0]->points);

        // Annulled games do not count for the Elo rating either (SPEC §2.5)
        $connection = $this->service(Connection::class);
        $player = $group->atPosition(1)->player->id->toRfc4122();
        self::assertFalse($connection->fetchOne('SELECT 1 FROM rating_day WHERE player_id = ?', [$player]));
        self::assertSame(
            ($group->entries->count() - 1) * ($group->entries->count() - 2),
            (int) $connection->fetchOne('SELECT sum(games) FROM rating_day'),
            'the games of the others, two players each',
        );
    }

    private function registerAll(): void
    {
        $registration = $this->service(TournamentRegistration::class);

        foreach ($this->fixture->clubs as $name => $club) {
            $registration->register(
                $this->fixture->tournament,
                $club,
                $registration->candidates($this->fixture->tournament, $club),
                $this->fixture->admins[$name],
            );
        }

        $this->flush();
    }

    private function playAll(TournamentGroup $group): void
    {
        GroupResults::record($group, $this->results($group), []);
    }

    /**
     * The player at the lower position wins every game 3:1.
     *
     * @return array<int, GameResult>
     */
    private function results(TournamentGroup $group): array
    {
        $results = [];

        foreach (GameOrder::pairs($group->entries->count()) as $index => [$home, $away]) {
            $results[$index + 1] = $home < $away
                ? GameResult::fromSetCount(3, 1, 3)
                : GameResult::fromSetCount(1, 3, 3);
        }

        return $results;
    }

    /**
     * @return list<TournamentGroup>
     */
    private function roundGroups(int $round): array
    {
        return $this->service(TournamentGroupRepository::class)->findByRoundAndCategory(
            $this->fixture->rounds[$round],
            $this->fixture->categories[1],
        );
    }

    private function entry(string $player): TournamentEntry
    {
        $entry = $this->service(TournamentEntryRepository::class)->findOneBy([
            'competition' => $this->fixture->tournament,
            'player' => $this->fixture->players[$player],
        ]);
        self::assertInstanceOf(TournamentEntry::class, $entry);

        return $entry;
    }

    private function flush(): void
    {
        $this->service(EntityManagerInterface::class)->flush();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    private function service(string $id): object
    {
        $service = self::getContainer()->get($id);
        self::assertInstanceOf($id, $service);

        return $service;
    }

    /**
     * Dates the groups (needed before publishing) and publishes them.
     */
    private function publish(TournamentRound $round, Category $category): void
    {
        $draw = $this->service(TournamentDraw::class);

        foreach ($this->service(TournamentGroupRepository::class)->findByRoundAndCategory(
            $round,
            $category,
        ) as $group) {
            $draw->schedule($group, $round->weekFrom->setTime(19, 30), null, null);
        }

        $draw->publish($round, $category);
    }
}
