<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Match\GameResult;
use App\Domain\Match\MatchFormat;
use App\Domain\Match\Side;
use App\Domain\Rating\ClosingMode;
use App\Domain\Rating\SeasonRatingClosing;
use App\Entity\LegacyImportKey;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Factory\AppUserFactory;
use App\Factory\CompetitionFactory;
use App\Factory\PersonFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\persist;
use function Zenstruck\Foundry\Persistence\repository;

/**
 * `app:player:merge-duplicates`: a person registered as several players (same name and e-mail) is merged into the
 * player with the highest licence number, and the ratings are rebuilt from the earliest season.
 */
#[ResetDatabase]
final class MergePlayerDuplicatesCommandTest extends KernelTestCase
{
    private Season $old;
    private Season $current;
    private Player $oldPlayer;
    private Player $newPlayer;

    #[\Override]
    protected function setUp(): void
    {
        $this->old = SeasonFactory::new()->forYear(2031)->create();
        $this->current = SeasonFactory::new()->forYear(2032)->current()->create();
        // The same person, registered again in a later season with a new licence number.
        $this->oldPlayer = $this->player('Anna', 'Muster', 'anna@example.com', 100);
        $this->newPlayer = $this->player('anna ', 'MUSTER', 'anna@example.com', 200);
        PlayerRegistrationFactory::createOne(['player' => $this->oldPlayer, 'season' => $this->old]);
        PlayerRegistrationFactory::createOne(['player' => $this->newPlayer, 'season' => $this->current]);
    }

    #[Test]
    public function aDryRunOnlyListsTheDuplicates(): void
    {
        $tester = self::tester();
        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('200: 2032/33', $tester->getDisplay());
        self::assertStringContainsString('100: 2031/32', $tester->getDisplay());
        self::assertNotNull(repository(Player::class)->find($this->oldPlayer->id));
    }

    #[Test]
    public function mergesIntoTheHighestLicenceNumberAndRebuildsTheRatings(): void
    {
        // Anna wins three singles in the old season (600 → 623), which is then frozen; in the new season she
        // starts again from 600 as a new player.
        $this->match($this->old, '2031-10-06 19:30', $this->oldPlayer);
        $this->closing()->close($this->old, null, ClosingMode::FreezeOnly);
        $this->match($this->current, '2032-10-04 19:30', $this->newPlayer);
        self::assertSame(600, $this->ratingBefore($this->newPlayer, '2032-10-04'));
        $oldPlayerId = $this->oldPlayer->id;
        $oldPersonId = $this->oldPlayer->person->id;
        $account = AppUserFactory::createOne(['person' => $this->oldPlayer->person, 'email' => 'anna@example.com']);
        persist(LegacyImportKey::class, ['key' => 'zh:licence:100', 'entityId' => $oldPlayerId]);

        $tester = self::tester();
        $tester->setInputs(['yes']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('1 duplicates merged, ratings rebuilt.', $tester->getDisplay());
        self::assertNull(repository(Player::class)->find($oldPlayerId));
        self::assertNull(repository(Person::class)->find($oldPersonId));
        $kept = $this->newPlayer->id->toRfc4122();
        self::assertSame(200, repository(Player::class)->find($this->newPlayer->id)?->licenceNumber);
        self::assertSame(
            [$kept],
            $this->connection()->fetchFirstColumn('SELECT DISTINCT player_id FROM player_registration ORDER BY 1'),
        );
        self::assertSame(
            ['2031-10-06', '2032-10-04'],
            $this->connection()->fetchFirstColumn('SELECT day FROM rating_day WHERE player_id = ? ORDER BY day', [
                $kept,
            ]),
            'one rating history with the games of both',
        );
        self::assertSame(
            $this->newPlayer->person->id->toRfc4122(),
            $this->connection()->fetchOne('SELECT person_id FROM app_user WHERE id = ?', [$account->id->toRfc4122()]),
        );
        self::assertSame(
            $kept,
            repository(LegacyImportKey::class)->findOneBy(['key' => 'zh:licence:100'])?->entityId->toRfc4122(),
        );
        // Frozen again on the same day, now with the old games: the new season starts from 623.
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM rating_freeze'));
        self::assertSame(
            623,
            (int) $this->connection()->fetchOne(
                'SELECT sr.rating FROM starting_rating sr
            JOIN rating_freeze f ON f.id = sr.freeze_id WHERE sr.player_id = ? AND f.frozen_on = ?',
                [
                    $kept,
                    '2032-05-31',
                ],
            ),
        );
        self::assertSame(623, $this->ratingBefore($this->newPlayer, '2032-10-04'));
    }

    #[Test]
    public function casesNeedingADecisionAreLeftAlone(): void
    {
        // Both registered in the same season.
        $ben = $this->player('Ben', 'Doppel', 'ben@example.com', 300);
        $benToo = $this->player('Ben', 'Doppel', 'ben@example.com', 301);
        PlayerRegistrationFactory::createOne(['player' => $ben, 'season' => $this->current]);
        PlayerRegistrationFactory::createOne(['player' => $benToo, 'season' => $this->current]);
        // No licence number at all.
        $this->player('Carla', 'Ohne', null, null);
        $this->player('Carla', 'Ohne', null, null);

        $tester = self::tester();
        $tester->setInputs(['no']);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $display = $tester->getDisplay();
        self::assertStringContainsString('registered in the same season', $display);
        self::assertStringContainsString('no licence number', $display);
        self::assertStringContainsString('Merge these 1 duplicates?', $display, 'only Anna');
        self::assertNotNull(repository(Player::class)->find($benToo->id));
    }

    private function player(string $firstName, string $lastName, ?string $email, ?int $licence): Player
    {
        $factory = PlayerFactory::new([
            'person' => PersonFactory::new(['firstName' => $firstName, 'lastName' => $lastName])->withEmail($email),
        ]);

        return (null === $licence ? $factory : $factory->withLicenceNumber($licence))->create();
    }

    /**
     * A league match the player wins with two others against three new players (3 singles each, all 3:0).
     */
    private function match(Season $season, string $at, Player $player): void
    {
        $competition = CompetitionFactory::createOne(['season' => $season]);
        $home = [$player, ...PlayerFactory::createMany(2)];
        $away = PlayerFactory::createMany(3);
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
                GameResult::fromSetCount(3, 0, 3),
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
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->persist($match);
        $entityManager->flush();
    }

    private function ratingBefore(Player $player, string $day): int
    {
        return (int) $this->connection()->fetchOne('SELECT rating_before FROM rating_day WHERE player_id = ? AND day = ?', [
            $player->id->toRfc4122(),
            $day,
        ]);
    }

    private function closing(): SeasonRatingClosing
    {
        $closing = self::getContainer()->get(SeasonRatingClosing::class);
        self::assertInstanceOf(SeasonRatingClosing::class, $closing);

        return $closing;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    private static function tester(): CommandTester
    {
        return new CommandTester(new Application(self::bootKernel())->find('app:player:merge-duplicates'));
    }
}
