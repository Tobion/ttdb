<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Club\ClubLogoStorage;
use App\Domain\Match\MatchStatus;
use App\Domain\Player\RegistrationStatus;
use App\Entity\Club;
use App\Entity\MatchGroup;
use App\Entity\MatchScheduleChange;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Factory\ClubFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Repository\ClubRepository;
use App\Repository\PlayerRepository;
use App\Story\AppStory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Attribute\ResetDatabase;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * Keeps the development fixtures (`bin/console foundry:load-fixtures main`) working.
 */
#[ResetDatabase]
final class DevFixturesTest extends KernelTestCase
{
    #[Test]
    public function loadsDevelopmentData(): void
    {
        AppStory::load();

        self::assertSame(14, ClubFactory::repository()->count(), '10 active and 2 inactive in Zürich, 2 in Bern');
        $clubs = ClubFactory::repository()->findAll();
        self::assertCount(4, array_filter($clubs, static fn(Club $club): bool => null !== $club->homepage));
        $withLogo = array_filter($clubs, static fn(Club $club): bool => null !== $club->logo);
        self::assertCount(4, $withLogo);
        $logos = self::getContainer()->get(ClubLogoStorage::class);
        \assert($logos instanceof ClubLogoStorage, description: 'club logo storage');

        foreach ($withLogo as $club) {
            self::assertSame('image/png', getimagesize((string) $logos->path($club))['mime'] ?? null);
        }
        self::assertSame(168, PlayerFactory::repository()->count());
        self::assertSame(303, PlayerRegistrationFactory::repository()->count([
            'status' => RegistrationStatus::Confirmed,
        ]));
        self::assertSame(3, PlayerFactory::repository()->count(['licenceNumber' => null]));
        self::assertSame(2, SeasonFactory::repository()->count(['current' => true]), 'one per region');
        $current = SeasonFactory::repository()->findOneBy(['current' => true, 'region' => RegionFactory::zurich()]);
        self::assertInstanceOf(Season::class, $current);
        self::assertSame('zh-2027-28', $current->slug);
        $activeClubs = self::getContainer()->get(ClubRepository::class);
        self::assertInstanceOf(ClubRepository::class, $activeClubs);
        self::assertCount(10, $activeClubs->findActiveIn($current));

        $players = self::getContainer()->get(PlayerRepository::class);
        self::assertInstanceOf(PlayerRepository::class, $players);
        $unregistered = $players->findNotRegisteredIn($current);
        self::assertCount(28, $unregistered, 'Examples for registering an existing player (12 from the other region).');
        self::assertCount(25, array_filter(
            $unregistered,
            static fn(Player $player): bool => null !== $player->licenceNumber,
        ));

        self::assertSame(24, TeamFactory::repository()->count(), '14 league teams, 10 cup teams');
        self::assertSame(0, TeamFactory::repository()->count(['category' => null]), 'All teams are assigned.');

        $matches = repository(TeamMatch::class);
        self::assertSame(36, $matches->count(['category' => null]), 'Double round robin of the league groups');
        self::assertSame(8, $matches->count() - 36, 'Cup brackets: A with 6 teams (5 matches), B with 4 (3)');
        self::assertSame(
            17,
            $matches->count(['status' => MatchStatus::Played]),
            'League (not the draft group D1) and cup A first round',
        );
        $draft = repository(MatchGroup::class)->findOneBy(['name' => 'Gruppe D1']);
        self::assertInstanceOf(MatchGroup::class, $draft);
        self::assertFalse($draft->isSchedulePublished(), 'D1 has a generated draft schedule');
        self::assertSame(6, $matches->count(['group' => $draft]));
        self::assertSame(4, repository(MatchScheduleChange::class)->count(), 'Postponed league match, 3 cup dates set');

        $previous = SeasonFactory::repository()->findOneBy(['slug' => 'zh-2026-27']);
        self::assertInstanceOf(Season::class, $previous);

        $candidates = array_map(static fn(Club $club): int => count($players->findRegisteredButNotIn(
            $club,
            $previous,
            $current,
        )), ClubFactory::repository()->findAll());
        sort($candidates);
        self::assertSame(
            [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 2, 2, 2, 4],
            $candidates,
            'Three clubs have two carry-over candidates each, the club which stopped has all its players',
        );
    }
}
