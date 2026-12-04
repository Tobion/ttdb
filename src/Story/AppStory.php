<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Player\LicenceNumberAllocator;
use App\Domain\Player\RegistrationConfirmer;
use App\Domain\Venue\Weekday;
use App\Entity\Club;
use App\Entity\Player;
use App\Entity\Season;
use App\Factory\AppUserFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\VenueFactory;
use Override;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Fake development data: two seasons (2026/27 past, 2027/28 current), clubs with venues, players with
 * licence numbers, registrations and classifications. Examples for the club admin: clubs 1–3 each have
 * 2 players from 2026/27 not yet registered for 2027/28 (carry over); 3 former players (licence, no
 * registration) and 3 players without licence and registration (register an existing player). Accounts (login via magic link, see Mailpit):
 * tk@example.com (TK) and tk-chef-{club number}@example.com (club admin of club 1–10). Load with
 * `bin/console foundry:load-fixtures main`. Contains no real personal data.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    private const int CLUBS = 10;
    private const int PLAYERS_PER_CLUB = 14;
    private const int UNREGISTERED_PLAYERS = 3;
    /** Clubs 1–3 have this many players from last season who are not registered for the current one. */
    private const int CLUBS_WITH_CARRY_OVER = 3;
    private const int NOT_YET_CARRIED_OVER = 2;

    public function __construct(
        private readonly RegistrationConfirmer $registrationConfirmer,
        private readonly LicenceNumberAllocator $licenceNumbers,
    ) {}

    #[Override]
    public function build(): void
    {
        $previous = SeasonFactory::new()->forYear(2026)->create();
        $current = SeasonFactory::new()->forYear(2027)->current()->create();
        $current->changeRegistrationDeadlines(
            new \DateTimeImmutable('2027-06-30'),
            new \DateTimeImmutable('2028-01-31'),
        );
        $current->addBlockedDate(
            new \DateTimeImmutable('2027-12-20'),
            new \DateTimeImmutable('2028-01-07'),
            'Weihnachtsferien',
        );

        AppUserFactory::new()->tk()->create(['email' => 'tk@example.com']);

        foreach (ClubFactory::createSequence(static fn(): iterable => array_map(
            static fn(int $number): array => ['number' => $number],
            range(1, self::CLUBS),
        )) as $club) {
            AppUserFactory::new()->adminOf($club)->create(['email' => sprintf(
                'tk-chef-%d@example.com',
                $club->number,
            )]);

            VenueFactory::createOne([
                'club' => $club,
                'weekday' => Weekday::cases()[$club->number % 4],
            ]);

            for ($i = 0; $i < self::PLAYERS_PER_CLUB; ++$i) {
                $player = PlayerFactory::createOne();

                foreach ([$previous, $current] as $season) {
                    $this->register($player, $season, $club);
                }
            }

            // Examples for "Spieler aus Vorsaison übernehmen": played last season, not registered yet.
            if ($club->number <= self::CLUBS_WITH_CARRY_OVER) {
                for ($i = 0; $i < self::NOT_YET_CARRIED_OVER; ++$i) {
                    $this->register(PlayerFactory::createOne(), $previous, $club);
                }
            }
        }

        $this->createUnregisteredPlayers($previous);
    }

    /**
     * Examples for "Bestehenden Spieler anmelden" (players without a registration in any season).
     */
    private function createUnregisteredPlayers(Season $previous): void
    {
        // Former players who paused: licence number (from the sequence) and a classification from 2026/27,
        // which is carried over when a club registers them again.
        for ($i = 0; $i < self::UNREGISTERED_PLAYERS; ++$i) {
            $player = PlayerFactory::createOne();
            $player->assignLicenceNumber($this->licenceNumbers->next());
            ClassificationFactory::createOne([
                'player' => $player,
                'season' => $previous,
                'validFrom' => $previous->startsOn,
            ]);
        }

        // New players whose registration was withdrawn before the TK confirmed it: no licence number yet.
        PlayerFactory::createMany(self::UNREGISTERED_PLAYERS);
    }

    private function register(Player $player, Season $season, Club $club): void
    {
        $registration = PlayerRegistrationFactory::createOne([
            'player' => $player,
            'season' => $season,
            'club' => $club,
            'registeredAt' => $season->startsOn->modify('-1 month'),
        ]);
        // Same path as the TK confirmation: assigns the licence number from the sequence.
        $this->registrationConfirmer->confirm($registration);

        ClassificationFactory::createOne([
            'player' => $player,
            'season' => $season,
            'validFrom' => $season->startsOn,
        ]);
    }
}
