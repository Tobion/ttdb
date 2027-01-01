<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Competition\CompetitionType;
use App\Domain\Content\ContentKey;
use App\Domain\Player\LicenceNumberAllocator;
use App\Domain\Player\RegistrationConfirmer;
use App\Domain\Team\TeamCreator;
use App\Domain\Team\TeamRoster;
use App\Domain\Venue\Weekday;
use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\ContentBlock;
use App\Entity\MatchGroup;
use App\Entity\Player;
use App\Entity\Season;
use App\Factory\AppUserFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\PlayerFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\RegionFactory;
use App\Factory\SeasonFactory;
use App\Factory\VenueFactory;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Fake development data: two seasons (2026/27 past, 2027/28 current), clubs with venues, players with
 * licence numbers, registrations and classifications. Examples for the club admin: clubs 1–3 each have
 * 2 players from 2026/27 not yet registered for 2027/28 (carry over); 3 former players (licence, no
 * registration) and 3 players without licence and registration (register an existing player). Accounts (login via magic link, see Mailpit):
 * tk@example.com (TK) and club-admin-{n}@example.com (club admin of club 1–10). Load with
 * `bin/console foundry:load-fixtures main`. Contains no real personal data.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    private const int CLUBS = 10;
    private const int SECOND_REGION_CLUBS = 2;
    private const int SECOND_REGION_PLAYERS = 6;
    private const int PLAYERS_PER_CLUB = 14;
    private const int UNREGISTERED_PLAYERS = 3;
    private const int FORMER_CLUB_PLAYERS = 4;
    /** Clubs 1–3 have this many players from last season who are not registered for the current one. */
    private const int CLUBS_WITH_CARRY_OVER = 3;
    private const int NOT_YET_CARRIED_OVER = 2;

    public function __construct(
        private readonly RegistrationConfirmer $registrationConfirmer,
        private readonly LicenceNumberAllocator $licenceNumbers,
        private readonly TeamCreator $teamCreator,
        private readonly TeamRoster $roster,
        private readonly EntityManagerInterface $entityManager,
        private readonly LeagueScheduleFixture $leagueSchedule,
        private readonly ClubProfileFixture $clubProfiles,
        private readonly CupDrawFixture $cupDraw,
        private readonly TournamentDevFixture $tournament,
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
        $this->createTexts();

        $playersByClub = [];
        $clubs = [];

        foreach (ClubFactory::createMany(self::CLUBS) as $index => $club) {
            // Clubs are numbered in creation order (1–10) for the examples below.
            $number = $index + 1;

            // Hall times: most clubs both, club 3 only the opening time, the last two none.
            $venue = match (true) {
                3 === $number => VenueFactory::new()->withHallTimes(closesAt: null),
                $number <= (self::CLUBS - 2) => VenueFactory::new()->withHallTimes(),
                default => VenueFactory::new(),
            };
            $venue->create(['club' => $club, 'weekday' => Weekday::cases()[$number % 4]]);

            for ($i = 0; $i < self::PLAYERS_PER_CLUB; ++$i) {
                $player = PlayerFactory::createOne();
                $playersByClub[$number][] = $player;
                $clubs[$number] = $club;

                foreach ([$previous, $current] as $season) {
                    $this->register($player, $season, $club);
                }
            }

            // The club admin plays in the club's first team (account and player share the person).
            AppUserFactory::new()->adminOf($club)->create([
                'email' => sprintf('club-admin-%d@example.com', $number),
                'person' => $playersByClub[$number][0]->person,
            ]);

            // Examples for "Spieler aus Vorsaison übernehmen": played last season, not registered yet.
            if ($number <= self::CLUBS_WITH_CARRY_OVER) {
                for ($i = 0; $i < self::NOT_YET_CARRIED_OVER; ++$i) {
                    $this->register(PlayerFactory::createOne(), $previous, $club);
                }
            }
        }

        $this->clubProfiles->apply($clubs);
        $this->createUnregisteredPlayers($previous);
        $cupCategories = $this->createCompetitions($current, $clubs, $playersByClub);
        $this->leagueSchedule->create();
        $this->cupDraw->create(...$cupCategories);
        $this->tournament->create($current, array_values($clubs));
        $this->createSecondRegion($playersByClub[self::CLUBS][0]);
        $this->createInactiveClubs($previous);
    }

    /**
     * Two Zürich clubs which don't take part in the current season (the region page lists them collapsed):
     * one played last season, the other never registered anybody.
     */
    private function createInactiveClubs(Season $previous): void
    {
        [$former] = ClubFactory::createMany(2);

        for ($i = 0; $i < self::FORMER_CLUB_PLAYERS; ++$i) {
            $this->register(PlayerFactory::createOne(), $previous, $former);
        }
    }

    /**
     * A second region (SPEC §2.9) with its own current season, two clubs and their players, so the pages show
     * several current seasons. The player switched from a Zürich club to a Bern club during the season.
     */
    private function createSecondRegion(Player $switched): void
    {
        $region = RegionFactory::createOne(['name' => 'Region Bern (Beispiel)', 'shortName' => 'Bern', 'slug' => 'be']);
        $season = SeasonFactory::new(['region' => $region])->forYear(2027)->current()->create();

        foreach (ClubFactory::createMany(self::SECOND_REGION_CLUBS, ['region' => $region]) as $index => $club) {
            VenueFactory::new()->withHallTimes()->create(['club' => $club, 'weekday' => Weekday::cases()[$index]]);

            for ($i = 0; $i < self::SECOND_REGION_PLAYERS; ++$i) {
                $this->register(PlayerFactory::createOne(), $season, $club);
            }

            if (0 === $index) {
                $this->register($switched, $season, $club);
            }
        }
    }

    /**
     * League 2027/28 (categories A–D with one Firmensport group each, 14 teams: 4 in A1 and B1, 3 in C1
     * and D1) and cup (category A: 6 teams, B: 4 teams). Clubs 1–4 have two league teams in different groups.
     *
     * @param array<int, Club> $clubs by number
     * @param array<int, list<Player>> $playersByClub
     *
     * @return array{Category, Category} cup categories A and B
     */
    private function createCompetitions(Season $season, array $clubs, array $playersByClub): array
    {
        $groups = $this->createLeagueGroups($season);
        // Clubs 1–4 have team 1 in A1/B1 and team 2 in C1/D1 (so substitutes from team 2 play in another
        // group); clubs 5–10 fill up A1 and B1 (4 teams each), C1 and D1 (3 teams each).
        $groupOfTeam = [
            1 => [$groups[0], $groups[2]],
            2 => [$groups[0], $groups[3]],
            3 => [$groups[1], $groups[2]],
            4 => [$groups[1], $groups[3]],
            5 => [$groups[0]],
            6 => [$groups[0]],
            7 => [$groups[1]],
            8 => [$groups[1]],
            9 => [$groups[2]],
            10 => [$groups[3]],
        ];
        $cupCategories = $this->createCupCategories($season);

        foreach ($playersByClub as $number => $players) {
            $teams = $number <= 4 ? [$players, array_slice($players, offset: 3)] : [$players];

            foreach ($teams as $index => $teamPlayers) {
                $this->createLeagueTeam($clubs[$number], $groupOfTeam[$number][$index] ?? $groups[3], $teamPlayers);
            }

            $this->createCupTeam($clubs[$number], $cupCategories[$number <= 6 ? 0 : 1], $players);
        }

        $this->entityManager->flush();

        return $cupCategories;
    }

    /**
     * @return list<MatchGroup> A1, B1, C1, D1
     */
    private function createLeagueGroups(Season $season): array
    {
        $league = new Competition($season, CompetitionType::League, 'Mannschaftsmeisterschaft', 'Meisterschaft');
        $league->changeHalves(
            new \DateTimeImmutable('2027-08-16'),
            new \DateTimeImmutable('2027-12-18'),
            new \DateTimeImmutable('2028-01-10'),
            new \DateTimeImmutable('2028-05-20'),
        );
        $this->persist($league);

        $groups = [];

        foreach (['A', 'B', 'C', 'D'] as $sort => $code) {
            $category = new Category($league, 'Kategorie ' . $code, $sort + 1);
            $group = new MatchGroup($category, 'Gruppe ' . $code . '1');
            $this->persist($category, $group);
            $groups[] = $group;
        }

        return $groups;
    }

    /**
     * @return array{Category, Category} A and B
     */
    private function createCupCategories(Season $season): array
    {
        $cup = new Competition($season, CompetitionType::Cup, 'Mannschaftscup', 'Cup');
        $categories = [new Category($cup, 'Kategorie A', 1), new Category($cup, 'Kategorie B', 2)];
        $this->persist($cup, ...$categories);

        return $categories;
    }

    /**
     * @param list<Player> $players the first three become regular players, the first one captain
     */
    private function createLeagueTeam(Club $club, MatchGroup $group, array $players): void
    {
        $league = $group->category->competition;
        $team = $this->teamCreator->create($league, $club, $this->teamCreator->nextNumber($league, $club));
        $this->roster->assign($team, array_slice($players, offset: 0, length: 3));
        $venue = $club->venues->first();
        $team->changeContact($players[0]->person, false === $venue ? null : $venue);
        $team->assignTo($group->category, $group);
        // The next team number of the club is read from the database.
        $this->entityManager->flush();
    }

    /**
     * @param list<Player> $players players 7 and 8 of the club form the cup team
     */
    private function createCupTeam(Club $club, Category $category, array $players): void
    {
        $cup = $category->competition;
        $team = $this->teamCreator->create($cup, $club, $this->teamCreator->nextNumber($cup, $club));
        $this->roster->assign($team, array_slice($players, offset: 6, length: 2));
        $team->assignTo($category, null);
    }

    /**
     * The start page and contact texts (the rows come from the migrations).
     */
    private function createTexts(): void
    {
        $text = $this->entityManager
            ->getRepository(ContentBlock::class)
            ->findOneBy(['key' => ContentKey::Home]) ?? new ContentBlock(ContentKey::Home);
        $text->rewrite(<<<'MARKDOWN'
            ## Saisonstart 2027/28

            Die Meisterschaft beginnt am **16. August**. Das [Wettspielreglement](https://example.com/wettspielreglement.pdf) gilt unverändert.

            - Cup: Die erste Runde ist bis Ende Oktober zu spielen.
            - Fragen an die TK: tk@example.com
            MARKDOWN, null, new \DateTimeImmutable('2027-08-01 10:00'));
        $this->persist($text);

        $contact = $this->entityManager
            ->getRepository(ContentBlock::class)
            ->findOneBy([
                'key' => ContentKey::Contact,
            ]) ?? new ContentBlock(ContentKey::Contact);
        $contact->rewrite(<<<'MARKDOWN'
            ## Technische Kommission (TK)

            Fragen zu Spielplan, Resultaten und Spielberechtigungen: tk@example.com

            ## Anmeldungen

            Spieler- und Mannschaftsanmeldungen erfassen die Club-Admins unter «Mein Verein».
            MARKDOWN, null, new \DateTimeImmutable('2027-08-01 10:00'));
        $this->persist($contact);
    }

    private function persist(object ...$entities): void
    {
        foreach ($entities as $entity) {
            $this->entityManager->persist($entity);
        }
    }

    /**
     * Examples for "Bestehenden Spieler anmelden" (players without a registration in any season).
     */
    private function createUnregisteredPlayers(Season $previous): void
    {
        // Former players who paused: licence number (from the sequence) and a classification from 2026/27,
        // which applies again when a club registers them (global, SPEC §2.9).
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
