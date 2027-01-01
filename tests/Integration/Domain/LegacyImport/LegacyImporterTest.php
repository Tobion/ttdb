<?php

declare(strict_types=1);

namespace App\Tests\Integration\Domain\LegacyImport;

use App\Domain\Competition\CompetitionType;
use App\Domain\LegacyImport\LegacyDataProblem;
use App\Domain\LegacyImport\LegacyImporter;
use App\Domain\LegacyImport\LegacyRow;
use App\Domain\LegacyImport\LegacySource;
use App\Domain\LegacyImport\LegacyTable;
use App\Domain\Match\Forfeit;
use App\Domain\Match\GameStatus;
use App\Domain\Match\MatchStatus;
use App\Domain\Match\Side;
use App\Domain\Tournament\CategoryAssignment;
use App\Domain\Tournament\EntryStatus;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\AppUser;
use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Game;
use App\Entity\MatchGroup;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\PlayerRegistration;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;
use App\Entity\TournamentRound;
use App\Entity\Venue;
use App\Factory\RegionFactory;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Attribute\ResetDatabase;

/**
 * A small fake legacy season (two clubs, the guest club, one league group, one ranking tournament evening)
 * imported through the domain (PLAN M16).
 */
#[ResetDatabase]
final class LegacyImporterTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    #[\Override]
    protected function setUp(): void
    {
        // Accounts are only created for a running season.
        self::mockTime('2024-10-15 12:00');
    }

    #[Test]
    public function importsASeason(): void
    {
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source());

        self::assertSame(
            [
                'League match 1: walkover flag ignored, the stored result 3:6 is imported.',
                'RLT round 2 not played yet: week estimated.',
                'RLT round 3 not played yet: week estimated.',
                'RLT round 4 not played yet: week estimated.',
                '2024/25 marked as the current season.',
            ],
            $report->notes,
        );
        self::assertSame(2, $report->counts['clubs'] ?? 0, 'the guest club is not imported');
        self::assertSame(6, $report->counts['registrations'] ?? 0, 'the guest player is not registered');
        self::assertSame(2, $report->counts['league matches'] ?? 0);
        self::assertSame(1, $report->counts['league forfeits'] ?? 0);
        self::assertSame(3, $report->counts['RLT games'] ?? 0);
        self::assertSame(1, $report->counts['club admins'] ?? 0);

        $season = self::repositoryCount(Season::class, ['slug' => 'zh-2024-25']);
        self::assertSame(1, $season);
        // A fresh database has no current season: the imported one becomes current.
        self::assertSame(1, self::repositoryCount(Season::class, ['slug' => 'zh-2024-25', 'current' => true]));
        self::assertSame(7, self::repositoryCount(Player::class), 'guest player imported too');
        self::assertSame(7, self::repositoryCount(Person::class), 'the official Anna is the player Anna');

        $matches = self::entityManager()->getRepository(TeamMatch::class)->findBy([], ['scheduledAt' => 'ASC']);
        self::assertCount(3, $matches);
        self::assertSame(MatchStatus::Played, $matches[0]->status);
        self::assertSame([3, 6], [$matches[0]->homeGames, $matches[0]->awayGames], 'two players each: 9 points');
        self::assertSame(
            '2024-10-15 19:30',
            $matches[0]->scheduledAt?->format('Y-m-d H:i'),
            'played on the postponed date',
        );
        self::assertSame(MatchStatus::Played, $matches[1]->status, 'cup match decided after three games');
        self::assertSame([3, 0], [$matches[1]->homeGames, $matches[1]->awayGames]);
        self::assertSame(
            [GameStatus::Played, GameStatus::Played, GameStatus::Played, GameStatus::NotPlayed, GameStatus::NotPlayed],
            array_map(static fn(Game $game): GameStatus => $game->status, $matches[1]->games->toArray()),
        );
        self::assertSame(MatchStatus::Forfeit, $matches[2]->status);
        self::assertSame(Forfeit::Away, $matches[2]->forfeit);
        self::assertSame('2025-02-05 20:00', $matches[2]->scheduledAt?->format('Y-m-d H:i'), 'home venue start');

        $user = self::entityManager()->getRepository(AppUser::class)->findOneBy(['email' => 'anna@example.com']);
        $club = self::entityManager()->getRepository(Club::class)->findOneBy(['legacyId' => 1]);
        self::assertInstanceOf(AppUser::class, $user);
        self::assertInstanceOf(Club::class, $club);
        self::assertTrue($user->isAdminOf($club));

        $group = self::entityManager()->getRepository(TournamentGroup::class)->findOneBy([]);
        self::assertInstanceOf(TournamentGroup::class, $group);
        self::assertSame('Kategorie 1', $group->category->name);
        self::assertSame(1, $report->counts['RLT absent players'] ?? 0);
        self::assertSame(
            [EntryStatus::Played, EntryStatus::Played, EntryStatus::Played, EntryStatus::Excused],
            array_map(
                static fn(TournamentGroupEntry $entry): EntryStatus => $entry->status,
                $group->entries->toArray(),
            ),
        );
        self::assertTrue(TournamentScoring::isComplete($group), 'the games of the absent player do not count');
    }

    #[Test]
    public function aRepeatedImportReplacesTheSeasonalData(): void
    {
        self::importer()->import(RegionFactory::zurich(), 2024, self::source());
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source());

        self::assertContains('Season 2024/25 imported before: its seasonal data was replaced.', $report->notes);
        self::assertSame(2, self::repositoryCount(Club::class));
        self::assertSame(2, self::repositoryCount(Venue::class));
        self::assertSame(7, self::repositoryCount(Person::class));
        self::assertSame(6, self::repositoryCount(PlayerRegistration::class));
        self::assertSame(3, self::repositoryCount(TeamMatch::class));
        self::assertSame(1, self::repositoryCount(AppUser::class));
    }

    #[Test]
    public function aDryRunSavesNothing(): void
    {
        $report = self::importer()->dryRun(RegionFactory::zurich(), 2024, self::source());

        self::assertSame(2, $report->counts['league matches'] ?? 0);
        self::assertSame(0, self::repositoryCount(Season::class));
        self::assertSame(0, self::repositoryCount(Club::class));
    }

    #[Test]
    public function importingANewerSeasonMakesItCurrent(): void
    {
        self::importer()->import(RegionFactory::zurich(), 2024, self::source());
        $report = self::importer()->import(RegionFactory::zurich(), 2025, self::source());

        self::assertContains('2025/26 marked as the current season.', $report->notes);
        self::assertSame(1, self::repositoryCount(Season::class, ['slug' => 'zh-2025-26', 'current' => true]));

        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source());
        self::assertSame(
            1,
            self::repositoryCount(Season::class, ['slug' => 'zh-2025-26', 'current' => true]),
            'not back',
        );
    }

    #[Test]
    public function aCurrentSeasonCreatedInTheAppStaysCurrent(): void
    {
        $season = new Season(
            RegionFactory::zurich(),
            2030,
            new \DateTimeImmutable('2030-08-01'),
            new \DateTimeImmutable('2031-05-31'),
        );
        $season->markCurrent(true);
        self::entityManager()->persist($season);
        self::entityManager()->flush();

        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source());

        self::assertSame(1, self::repositoryCount(Season::class, ['slug' => 'zh-2030-31', 'current' => true]));
        self::assertNotContains('2024/25 marked as the current season.', $report->notes);
    }

    #[Test]
    public function olderSeasonsResultsAreReadAsTheOldAppShowedThem(): void
    {
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            // Match 1 entered but not confirmed by the TK; match 2 a walkover without the flag (no games stored).
            'MMMatches' => self::changeRows([0 => ['MMStatus' => 1, 'MMwo' => 0], 1 => ['MMwo' => 0]]),
            // Match 1 stored twice (the whole sequence of games again).
            'Spielresultate' => self::repeatRows(5),
            // "15.10.2024" stored as 2015-10-20.
            'Events' => self::changeRows([0 => ['EvDate1' => '2015-10-20']]),
        ]));

        $matches = self::entityManager()->getRepository(TeamMatch::class)->findBy([], ['scheduledAt' => 'ASC']);
        self::assertSame(1, $report->counts['unconfirmed league results'] ?? 0);
        self::assertSame('2024-10-15 19:30', $matches[0]->scheduledAt?->format('Y-m-d H:i'), 'date read back');
        self::assertSame([3, 6], [$matches[0]->homeGames, $matches[0]->awayGames], 'unconfirmed, stored twice: once');
        self::assertSame(MatchStatus::Forfeit, $matches[2]->status, 'walkover without flag');
        self::assertSame(Forfeit::Away, $matches[2]->forfeit);
    }

    #[Test]
    public function aPlayerWithoutLicenceNumberIsAnUnknownPlayer(): void
    {
        // Match 1: Beta's second player played (both singles, the doubles), but was not recorded (licence 0).
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            'Spielresultate' => self::changeRows([
                1 => ['SrLiz21' => 0],
                3 => ['SrLiz21' => 0],
                4 => ['SrLiz22' => 0],
            ]),
        ]));

        $match = self::entityManager()->getRepository(TeamMatch::class)->findBy([], ['scheduledAt' => 'ASC'])[0];
        self::assertSame(MatchStatus::Played, $match->status);
        self::assertSame([3, 6], [$match->homeGames, $match->awayGames]);
        $unknown = array_filter(
            ['X', 'Y', 'Z'],
            static fn(string $position): bool => (
                !$match->isPositionEmpty(Side::Away, $position)
                && null === $match->lineupPlayer(Side::Away, $position)
            ),
        );
        self::assertCount(1, $unknown, 'one position with an unknown player (not empty)');
        self::assertSame([], array_filter($report->notes, static fn(string $note): bool => str_contains(
            $note,
            'no result',
        )));
    }

    #[Test]
    public function olderSeasonsTeamsAreAdapted(): void
    {
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            // Alpha 1 plays in Beta's hall and has 4 regular players.
            'Mannschaften' => self::changeRows([0 => ['MaHtNr1' => 2]]),
            'Spielerstatus' => self::addRows([
                ['LizNr' => 102, 'MaNr' => 1, 'Status' => 1],
                ['LizNr' => 103, 'MaNr' => 1, 'Status' => 1],
                ['LizNr' => 990, 'MaNr' => 1, 'Status' => 1],
            ]),
        ]));

        $team = self::leagueTeam('Alpha 1');
        self::assertNull($team->venue, "another club's hall is no venue of the team");
        self::assertContains("Alpha 1 plays in another club's hall: no venue of its own.", $report->notes);
        self::assertCount(3, $team->players());
        self::assertContains('Alpha 1 had 4 regular players: the 3 who played most kept.', $report->notes);
        // The two who played (Anna, Bruno) are among them.
        $names = array_map(static fn(Player $player): string => $player->person->firstName, $team->players());
        self::assertContains('Anna', $names);
        self::assertContains('Bruno', $names);
    }

    #[Test]
    public function aCupMatchStoredInAnotherCategoryIsPutWhereItsTeamsAre(): void
    {
        $report = self::importer()
            ->import(RegionFactory::zurich(), 2024, self::source(['MCMatches' => self::changeRows([0 => [
                'MCKat' => 0,
            ]])]));

        self::assertContains('Cup match 3: stored in category 0, its teams are in category 1.', $report->notes);
        $match = self::entityManager()->getRepository(TeamMatch::class)->findOneBy(['cupRound' => 1]);
        self::assertInstanceOf(TeamMatch::class, $match);
        self::assertSame(MatchStatus::Played, $match->status);
        self::assertSame([3, 0], [$match->homeGames, $match->awayGames]);
    }

    #[Test]
    public function aCupMatchGoesToTheTeamWhosePlayersPlayed(): void
    {
        // Stored with a wrong team number: Beta 1's players played.
        $report = self::importer()
            ->import(RegionFactory::zurich(), 2024, self::source(['MCMatches' => self::changeRows([0 => [
                'MCMaNr2' => 2,
            ]])]));

        self::assertContains(
            'Cup match 3: team 2-2 stored, but the players of team 2-1 played – taken as theirs.',
            $report->notes,
        );
        $match = self::entityManager()->getRepository(TeamMatch::class)->findOneBy(['cupRound' => 1]);
        self::assertInstanceOf(TeamMatch::class, $match);
        self::assertSame('Beta 1', $match->awayTeam?->name);
        self::assertSame(MatchStatus::Played, $match->status);
    }

    #[Test]
    public function aCupDoublesIsRecordedWithThePlayersWhoPlayedIt(): void
    {
        // Fritz (203) played the doubles but no single.
        $report = self::importer()
            ->import(RegionFactory::zurich(), 2024, self::source(['Spielresultate' => self::changeRows([7 => [
                'SrLiz22' => 203,
            ]])]));

        self::assertNotContains('Match 3: no result imported – No lineup fits the stored singles.', $report->notes);
        $match = self::entityManager()->getRepository(TeamMatch::class)->findOneBy(['cupRound' => 1]);
        self::assertInstanceOf(TeamMatch::class, $match);
        self::assertSame(MatchStatus::Played, $match->status);
        $doubles = $match->games->filter(static fn(Game $game): bool => 3 === $game->number)->first();
        self::assertInstanceOf(Game::class, $doubles);
        self::assertSame(
            ['Dora', 'Fritz'],
            array_map(
                static fn(?Player $player): ?string => $player?->person->firstName,
                $doubles->playersOf(Side::Away),
            ),
        );
    }

    #[Test]
    public function aCupMatchNotStoredIsAWalkoverForTheTeamThatPlayedOn(): void
    {
        // Alpha 2 (seed 3) – Beta 1 (seed 2) not stored, Beta 1 played the final (the stored match).
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source(['MCMann' => self::addRows([
            [
                'CMInd' => 3,
                'CMClNr' => 1,
                'CMMaNr' => 2,
                'CMLiz1' => 103,
                'CMLiz2' => 0,
                'CMKat' => 1,
                'CMSetz' => 3,
            ],
        ])]));

        self::assertContains(
            'Kategorie A, round 1: Alpha 2 – Beta 1 not stored, Beta 1 played the next round – walkover.',
            $report->notes,
        );
        $match = self::entityManager()->getRepository(TeamMatch::class)->findOneBy(['cupRound' => 1]);
        self::assertInstanceOf(TeamMatch::class, $match);
        self::assertSame(MatchStatus::Forfeit, $match->status);
        self::assertSame(Forfeit::Home, $match->forfeit);
    }

    #[Test]
    public function aThirdRoundWithOneGroupPerCategoryWasTheFinal(): void
    {
        // Like until 2017/18: two rounds of group evenings, then one final.
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            'Events' => self::addRows([
                ['EvNr' => 202, 'EvType' => 'RL', 'EvDate' => '2024-11-26', 'EvTime' => '19:30:00'],
                ['EvNr' => 203, 'EvType' => 'RL', 'EvDate' => '2025-03-04', 'EvTime' => '19:30:00'],
            ]),
            'Teilnehmer' => self::addRows([
                ['TlnEvNr' => 202, 'TlnPos' => 1, 'TlnLizNr' => 101],
                ['TlnEvNr' => 202, 'TlnPos' => 2, 'TlnLizNr' => 201],
                ['TlnEvNr' => 203, 'TlnPos' => 1, 'TlnLizNr' => 102],
                ['TlnEvNr' => 203, 'TlnPos' => 2, 'TlnLizNr' => 201],
            ]),
        ]));

        self::assertContains('RLT: 3 rounds, the last one the final (evenings: 1).', $report->notes);
        self::assertNotContains('RLT round 4 not played yet: week estimated.', $report->notes);
        $rounds = self::entityManager()->getRepository(TournamentRound::class)->findBy([], ['number' => 'ASC']);
        self::assertSame(
            ['1. Runde', '2. Runde', 'Finalrunde'],
            array_map(static fn(TournamentRound $round): string => $round->name, $rounds),
        );
        $final = self::entityManager()->getRepository(TournamentGroup::class)->findOneBy(['round' => $rounds[2]]);
        self::assertInstanceOf(TournamentGroup::class, $final);
        self::assertSame('Final', $final->name);
    }

    #[Test]
    public function aFinishedSeasonGetsClassificationRangesFromItsPlayers(): void
    {
        $range = static fn(string $name): array => (static fn(Category $category): array => [
            $category->classificationMin,
            $category->classificationMax,
        ])(self::entityManager()->getRepository(Category::class)->findOneBy(['name' => $name]) ?? self::fail($name));

        // Running: today's ranges.
        self::importer()->import(RegionFactory::zurich(), 2024, self::twoCategorySource());
        self::assertSame([5, null], $range('Kategorie 1'));

        // Finished: the weaker category from 1 to Bruno's 5, the stronger one from 6 – Dora (5) is outside.
        self::mockTime('2025-12-01 12:00');
        self::importer()->import(RegionFactory::zurich(), 2024, self::twoCategorySource());
        self::entityManager()->clear();

        self::assertSame([6, null], $range('Kategorie 1'));
        self::assertSame([1, 5], $range('Kategorie 2'));
        self::assertNull(
            self::entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Kategorie 3']),
            'no category without players',
        );
        $entries = self::entityManager()->getRepository(TournamentEntry::class)->findAll();
        $assignments = [];

        foreach ($entries as $entry) {
            $assignments[$entry->player->person->firstName] = $entry->categoryAssignment;
        }

        self::assertSame(CategoryAssignment::Manual, $assignments['Dora']);
        self::assertSame(CategoryAssignment::Automatic, $assignments['Anna']);
        self::assertSame(CategoryAssignment::Automatic, $assignments['Bruno']);
    }

    #[Test]
    public function anRltGameStoredAs00WasNotPlayed(): void
    {
        // The evening's third game (Dora – Bruno, 3:0) stored as 0:0.
        $report = self::importer()
            ->import(RegionFactory::zurich(), 2024, self::source(['Spielresultate' => self::changeRows([
                10 => ['SrSatz1' => 0, 'SrSatz2' => 0],
            ])]));

        self::assertSame(2, $report->counts['RLT games'] ?? 0);
        self::assertSame(1, $report->counts['RLT games not played'] ?? 0);
        $group = self::entityManager()->getRepository(TournamentGroup::class)->findOneBy([]);
        self::assertInstanceOf(TournamentGroup::class, $group);
        self::assertContains(GameStatus::NotPlayed, array_map(
            static fn(Game $game): GameStatus => $game->status,
            $group->games->toArray(),
        ));
        self::assertTrue(TournamentScoring::isComplete($group), 'the group is complete');
    }

    #[Test]
    public function aFinalNotPlayedToTheEndHasItsMissingGamesNotPlayed(): void
    {
        // Two rounds of evenings, then the final of Anna, Bruno and Dora: Bruno – Dora was not played.
        $game = static fn(int $number, int $home, int $away, int $homeSets, int $awaySets): array => [
            'SrNr' => $number,
            'SrEvNr' => 203,
            'SrType' => 'E',
            'SrLiz11' => $home,
            'SrLiz12' => 0,
            'SrLiz21' => $away,
            'SrLiz22' => 0,
            'SrSatz1' => $homeSets,
            'SrSatz2' => $awaySets,
        ];
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            'Events' => self::addRows([
                ['EvNr' => 202, 'EvType' => 'RL', 'EvDate' => '2024-11-26', 'EvTime' => '19:30:00'],
                ['EvNr' => 203, 'EvType' => 'RL', 'EvDate' => '2025-03-04', 'EvTime' => '19:30:00'],
            ]),
            'Teilnehmer' => self::addRows([
                ['TlnEvNr' => 202, 'TlnPos' => 1, 'TlnLizNr' => 101],
                ['TlnEvNr' => 202, 'TlnPos' => 2, 'TlnLizNr' => 201],
                ['TlnEvNr' => 203, 'TlnPos' => 1, 'TlnLizNr' => 101],
                ['TlnEvNr' => 203, 'TlnPos' => 2, 'TlnLizNr' => 102],
                ['TlnEvNr' => 203, 'TlnPos' => 3, 'TlnLizNr' => 201],
            ]),
            'Spielresultate' => self::addRows([$game(20, 101, 102, 3, 0), $game(21, 101, 201, 3, 1)]),
        ]));

        self::assertContains(
            'RLT evening 203: final not played to the end, game 3 recorded as not played.',
            $report->notes,
        );
        self::assertNotContains('RLT evening 203: games between players who came are missing.', $report->notes);
        $final = self::entityManager()->getRepository(TournamentGroup::class)->findOneBy(['name' => 'Final']);
        self::assertInstanceOf(TournamentGroup::class, $final);
        self::assertTrue(TournamentScoring::isComplete($final));
    }

    #[Test]
    public function aPlayerWhoChangedCategoryIsEnteredWhereTheyPlayedMost(): void
    {
        // Two finals start two categories: Anna and Dora (207), Emil, Carla and Bruno (208). Bruno played
        // round 1 with Anna and Dora (201), then twice with Emil and Carla (206, 208).
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::twoCategorySource());

        self::assertContains(
            'RLT evening 201: player 102 skipped (played most evenings in another category).',
            $report->notes,
        );
        $entries = self::entityManager()->getRepository(TournamentEntry::class)->findAll();
        $categoryOf = [];

        foreach ($entries as $entry) {
            $categoryOf[$entry->player->person->firstName] = $entry->category?->name;
        }

        self::assertSame($categoryOf['Emil'], $categoryOf['Bruno']);
        self::assertNotSame($categoryOf['Anna'], $categoryOf['Bruno']);
    }

    #[Test]
    public function aClubRenamedInANewerSeasonGetsTheNewSlugAndItsTeamsTheNewName(): void
    {
        $renamed = self::source(['Clubs' => self::changeRows([0 => ['ClBez' => 'Gamma AG', 'ClKBez' => 'Gamma']])]);
        $teamNames = static fn(): array => array_map(
            static fn(Team $team): string => $team->name,
            self::entityManager()->getRepository(Team::class)->findAll(),
        );

        self::importer()->import(RegionFactory::zurich(), 2024, self::source());
        $report = self::importer()->import(RegionFactory::zurich(), 2025, $renamed);
        self::entityManager()->clear();

        self::assertContains('Club Gamma: slug alpha → gamma (renamed).', $report->notes);
        $club = self::entityManager()->getRepository(Club::class)->findOneBy(['legacyId' => 1]);
        self::assertInstanceOf(Club::class, $club);
        self::assertSame('gamma', $club->slug);
        self::assertNotContains('Alpha 1', $teamNames(), 'the 2024/25 teams follow');
        self::assertContains('Gamma 1', $teamNames());

        // An older season imported again leaves the newest season's slugs alone.
        self::importer()->import(RegionFactory::zurich(), 2024, self::source());
        self::entityManager()->clear();
        self::assertSame(
            'gamma',
            self::entityManager()->getRepository(Club::class)->findOneBy(['legacyId' => 1])?->slug,
        );
    }

    #[Test]
    public function venuesTheNewestSeasonDoesNotUseAreInactive(): void
    {
        self::importer()->import(RegionFactory::zurich(), 2024, self::source());
        // The newer season without Beta's hall slot.
        $report = self::importer()
            ->import(RegionFactory::zurich(), 2025, self::source(['Hallentermine' => self::removeRows([1])]));
        self::entityManager()->clear();

        self::assertSame(1, $report->counts['venues inactive (not used any more)'] ?? 0);
        $active = [];

        foreach (self::entityManager()->getRepository(Venue::class)->findAll() as $venue) {
            $active[$venue->club->shortName] = $venue->active;
        }

        // findAll() has no order
        ksort($active);
        self::assertSame(['Alpha' => true, 'Beta' => false], $active);
    }

    #[Test]
    public function aPastSeasonCreatesNoAccounts(): void
    {
        self::mockTime('2027-12-01 12:00');

        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source());

        self::assertSame(0, self::repositoryCount(AppUser::class));
        self::assertContains(
            'No accounts: the season is not running (club admins of old seasons stay out).',
            $report->notes,
        );
    }

    #[Test]
    public function aSeasonNotCreatedByTheImportIsNotTouched(): void
    {
        $season = new Season(
            RegionFactory::zurich(),
            2024,
            new \DateTimeImmutable('2024-08-01'),
            new \DateTimeImmutable('2025-05-31'),
        );
        self::entityManager()->persist($season);
        self::entityManager()->flush();

        $this->expectException(LegacyDataProblem::class);
        self::importer()->import(RegionFactory::zurich(), 2024, self::source());
    }

    #[Test]
    public function anotherRegionsSeasonIsImportedIntoThatRegion(): void
    {
        self::importer()->import(RegionFactory::zurich(), 2024, self::source());
        $bern = RegionFactory::createOne(['slug' => 'be']);
        // Bern's old app: Anna under the same number (one person), its 102 is another person than Zürich's Bruno.
        $bernSource = self::source(['Spieler' => self::changeRows([1 => ['Name' => 'Zweiter', 'Vorname' => 'Xaver']])]);

        $report = self::importer()->import($bern, 2024, $bernSource);

        self::assertSame(1, self::repositoryCount(Season::class, ['slug' => 'zh-2024-25']));
        self::assertSame(1, self::repositoryCount(Season::class, ['slug' => 'be-2024-25']));
        self::assertSame(2, self::repositoryCount(Club::class, ['region' => $bern]), 'Bern\'s clubs 1 and 2');
        $anna = self::player(101);
        self::assertSame(
            2,
            self::repositoryCount(PlayerRegistration::class, ['player' => $anna]),
            'one player, both regions',
        );
        self::assertSame('Bruno', self::player(102)->person->firstName, 'Zürich keeps its number');
        $xaver = self::entityManager()->getRepository(Person::class)->findOneBy(['firstName' => 'Xaver']);
        self::assertInstanceOf(Person::class, $xaver);
        $xaverPlayer = self::entityManager()->getRepository(Player::class)->findOneBy(['person' => $xaver]);
        self::assertGreaterThanOrEqual(5000, $xaverPlayer?->licenceNumber, 'a new number from the sequence');
        self::assertContains('Licence 102 belongs to a player of another region: a new number.', $report->notes);

        // A repeated import finds Bern's players again (no new ones).
        $players = self::repositoryCount(Player::class);
        self::importer()->import($bern, 2024, $bernSource);
        self::assertSame($players, self::repositoryCount(Player::class));
    }

    #[Test]
    public function theSeniorsCategoryIsACompetitionOfItsOwn(): void
    {
        // Bern: category S (age category) alongside A with the same team numbers.
        self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            'Spielgruppen' => self::addRows([['SgNr' => 4, 'SgKat' => 'S', 'SgGruppe' => 4, 'SgAKat' => 1]]),
            'Mannschaften' => self::addRows([
                ['MaInd' => 3, 'MaClNr' => 1, 'MaNr' => 1, 'MaSgNr' => 4, 'MaCapt' => 0, 'MaHtNr1' => 1],
                ['MaInd' => 4, 'MaClNr' => 2, 'MaNr' => 1, 'MaSgNr' => 4, 'MaCapt' => 0, 'MaHtNr1' => 2],
            ]),
        ]));

        $seniors = self::entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Kategorie S']);
        self::assertInstanceOf(Category::class, $seniors);
        self::assertSame('Seniorenmeisterschaft', $seniors->competition->name);
        self::assertSame('Senioren', $seniors->competition->shortName);
        self::assertSame(2, self::repositoryCount(Team::class, ['competition' => $seniors->competition]));
        // Teams of their own, named as in the old app: "Alpha S1" next to the championship's "Alpha 1".
        $seniorsTeam = self::entityManager()
            ->getRepository(Team::class)
            ->findOneBy([
                'competition' => $seniors->competition,
                'number' => 1,
                'club' => self::entityManager()->getRepository(Club::class)->findOneBy(['shortName' => 'Alpha']),
            ]);
        self::assertSame('Alpha S1', $seniorsTeam?->name);
        self::assertSame(
            ['Gruppe S1'],
            array_map(static fn(MatchGroup $group): string => $group->name, self::entityManager()
                ->getRepository(MatchGroup::class)
                ->findBy(['category' => $seniors])),
            'the category\'s only group is number 1 (stored as 4)',
        );
        $league = self::entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Kategorie A']);
        self::assertSame('Mannschaftsmeisterschaft', $league?->competition->name);
        self::assertSame('Alpha 1', self::leagueTeam('Alpha 1')->name);
    }

    #[Test]
    public function aSeasonThatIsOverDoesNotBecomeCurrent(): void
    {
        self::mockTime('2027-12-01 12:00');

        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source());

        self::assertSame(0, self::repositoryCount(Season::class, ['current' => true]));
        self::assertContains('2024/25 is over: not marked as the current season.', $report->notes);
    }

    #[Test]
    public function aPastSeasonLeavesOutWhatNeverHappened(): void
    {
        self::mockTime('2027-12-01 12:00');
        $source = self::source([
            // A group prepared without teams, a cup with teams but no match stored.
            'Spielgruppen' => self::addRows([['SgNr' => 2, 'SgKat' => 'B', 'SgGruppe' => 1]]),
            'MCMatches' => static fn(array $rows): array => [],
        ]);

        $report = self::importer()->import(RegionFactory::zurich(), 2024, $source);

        self::assertNull(self::entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Kategorie B']));
        self::assertNotNull(
            self::entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Kategorie A']),
        );
        self::assertSame(0, self::repositoryCount(Competition::class, ['type' => CompetitionType::Cup]));
        self::assertContains('Group B1 without teams: not imported.', $report->notes);
        self::assertContains('Cup without matches: not imported.', $report->notes);
    }

    #[Test]
    public function aRunningSeasonKeepsItsEmptyGroupsAndItsCupBeforeTheDraw(): void
    {
        self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            'Spielgruppen' => self::addRows([['SgNr' => 2, 'SgKat' => 'B', 'SgGruppe' => 1]]),
            'MCMatches' => static fn(array $rows): array => [],
        ]));

        self::assertNotNull(
            self::entityManager()->getRepository(Category::class)->findOneBy(['name' => 'Kategorie B']),
        );
        self::assertSame(1, self::repositoryCount(Competition::class, ['type' => CompetitionType::Cup]));
    }

    /**
     * The league team of that name (of the championship, not the seniors' league or the cup).
     */
    private static function leagueTeam(string $name): Team
    {
        foreach (self::entityManager()->getRepository(Team::class)->findAll() as $team) {
            if ($name === $team->name && 'Mannschaftsmeisterschaft' === $team->competition->name) {
                return $team;
            }
        }

        self::fail(sprintf('No league team %s.', $name));
    }

    private static function player(int $licence): Player
    {
        $player = self::entityManager()->getRepository(Player::class)->findOneBy(['licenceNumber' => $licence]);
        self::assertInstanceOf(Player::class, $player);

        return $player;
    }

    /**
     * The fixture with five more RLT evenings over three rounds: two finals, so two categories – Anna (6) and
     * Dora (5); Emil (3), Carla (2) and Bruno (5), who played round 1 with Anna and Dora.
     */
    private static function twoCategorySource(): LegacySource
    {
        $participants = [
            204 => [202, 103],
            205 => [101, 201],
            206 => [202, 103, 102],
            207 => [101, 201],
            208 => [202, 103, 102],
        ];

        return self::source([
            'Events' => self::addRows([
                ['EvNr' => 204, 'EvType' => 'RL', 'EvDate' => '2024-09-25', 'EvTime' => '19:30:00'],
                ['EvNr' => 205, 'EvType' => 'RL', 'EvDate' => '2024-11-26', 'EvTime' => '19:30:00'],
                ['EvNr' => 206, 'EvType' => 'RL', 'EvDate' => '2024-11-27', 'EvTime' => '19:30:00'],
                ['EvNr' => 207, 'EvType' => 'RL', 'EvDate' => '2025-03-04', 'EvTime' => '19:30:00'],
                ['EvNr' => 208, 'EvType' => 'RL', 'EvDate' => '2025-03-05', 'EvTime' => '19:30:00'],
            ]),
            'Teilnehmer' => self::addRows(array_merge(...array_map(
                static fn(int $event, array $licences): array => array_map(
                    static fn(int $position, int $licence): array => [
                        'TlnEvNr' => $event,
                        'TlnPos' => $position + 1,
                        'TlnLizNr' => $licence,
                    ],
                    array_keys($licences),
                    $licences,
                ),
                array_keys($participants),
                $participants,
            ))),
        ]);
    }

    private static function importer(): LegacyImporter
    {
        $importer = self::getContainer()->get(LegacyImporter::class);
        self::assertInstanceOf(LegacyImporter::class, $importer);

        return $importer;
    }

    private static function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $criteria
     */
    private static function repositoryCount(string $class, array $criteria = []): int
    {
        return self::entityManager()->getRepository($class)->count($criteria);
    }

    /**
     * A change of the fake source: values of rows by index.
     *
     * @param array<int, array<string, scalar>> $values
     *
     * @return \Closure(list<array<string, scalar>>): list<array<string, scalar>>
     */
    private static function changeRows(array $values): \Closure
    {
        return static function (array $rows) use ($values): array {
            foreach ($values as $index => $changes) {
                $rows[$index] = [...($rows[$index] ?? []), ...$changes];
            }

            return array_values($rows);
        };
    }

    /**
     * A change of the fake source: the rows at these indexes left out.
     *
     * @param list<int> $indexes
     *
     * @return \Closure(list<array<string, scalar>>): list<array<string, scalar>>
     */
    private static function removeRows(array $indexes): \Closure
    {
        return static fn(array $rows): array => array_values(array_diff_key($rows, array_flip($indexes)));
    }

    #[Test]
    public function anEmailUsedSeveralTimesStaysWithTheFirstPerson(): void
    {
        $report = self::importer()->import(RegionFactory::zurich(), 2024, self::source([
            // Anna is also the official of the other club, entered once more.
            'Clubs' => self::changeRows([1 => ['ClTkChef' => 2]]),
            'Offizielle' => self::addRows([[
                'Nummer' => 2,
                'Name' => 'Muster',
                'Vorname' => 'Anna',
                'ClubNr' => 2,
                'EMail1' => 'Anna@Example.com',
            ]]),
        ]));

        self::assertContains('E-mail of Anna Muster not imported: it already belongs to Anna Muster.', $report->notes);
        self::assertCount(1, self::entityManager()
            ->getRepository(Person::class)
            ->findBy([
                'email' => 'anna@example.com',
            ]));
        $users = self::entityManager()->getRepository(AppUser::class)->findAll();
        self::assertCount(1, $users);
        self::assertSame('anna@example.com', $users[0]->person->email);
        self::assertCount(2, $users[0]->administeredClubs(), 'one account for both clubs');
    }

    /**
     * A change of the fake source: these rows added.
     *
     * @param list<array<string, scalar>> $added
     *
     * @return \Closure(list<array<string, scalar>>): list<array<string, scalar>>
     */
    private static function addRows(array $added): \Closure
    {
        return static fn(array $rows): array => [...$rows, ...$added];
    }

    /**
     * A change of the fake source: the first rows once more at the end (a match stored twice).
     *
     * @return \Closure(list<array<string, scalar>>): list<array<string, scalar>>
     */
    private static function repeatRows(int $count): \Closure
    {
        return static fn(array $rows): array => [...$rows, ...array_slice($rows, offset: 0, length: $count)];
    }

    /**
     * The fake season; "changes" adjust a table's rows for a test (by table name).
     *
     * @param array<string, \Closure(list<array<string, scalar>>): list<array<string, scalar>>> $changes
     */
    private static function source(array $changes = []): LegacySource
    {
        return new class($changes) implements LegacySource {
            /**
             * @param array<string, \Closure(list<array<string, scalar>>): list<array<string, scalar>>> $changes
             */
            public function __construct(
                private readonly array $changes,
            ) {}

            public function rows(LegacyTable $table): array
            {
                $rows = match ($table) {
                    LegacyTable::Clubs => [
                        ['ClNr' => 1, 'ClBez' => 'Alpha Versicherungen', 'ClKBez' => 'Alpha', 'ClTkChef' => 1],
                        ['ClNr' => 2, 'ClBez' => 'Beta Bank', 'ClKBez' => 'Beta', 'ClTkChef' => 0],
                        ['ClNr' => 99, 'ClBez' => 'Gäste', 'ClKBez' => 'Gäste', 'ClTkChef' => 0],
                    ],
                    LegacyTable::Venues => [
                        [
                            'SlNr' => 1,
                            'SlBez' => 'Turnhalle Nord',
                            'SlStr' => 'Nordstrasse 1',
                            'SlPLZ' => 8000,
                            'SlOrt' => 'Zürich',
                        ],
                    ],
                    LegacyTable::HallSlots => [
                        [
                            'HtNr' => 1,
                            'HtClNr' => 1,
                            'HtSlNr' => 1,
                            'HtTag' => 'Di',
                            'HtBegin' => '19:00:00',
                            'HtEnd' => '22:00:00',
                            'HtSBegin' => '19:30:00',
                        ],
                        [
                            'HtNr' => 2,
                            'HtClNr' => 2,
                            'HtSlNr' => 1,
                            'HtTag' => 'Mi',
                            'HtBegin' => '19:00:00',
                            'HtEnd' => '22:00:00',
                            'HtSBegin' => '20:00:00',
                        ],
                    ],
                    LegacyTable::Officials => [
                        [
                            'Nummer' => 1,
                            'Name' => 'Muster',
                            'Vorname' => 'Anna',
                            'ClubNr' => 1,
                            'EMail1' => 'anna@example.com',
                        ],
                    ],
                    LegacyTable::Players => [
                        self::player(101, 1, 'Muster', 'Anna', 6),
                        self::player(102, 1, 'Beispiel', 'Bruno', 5),
                        self::player(103, 1, 'Test', 'Carla', 2),
                        self::player(201, 2, 'Probe', 'Dora', 5),
                        self::player(202, 2, 'Fiktiv', 'Emil', 3),
                        self::player(203, 2, 'Erfunden', 'Fritz', 5),
                        self::player(990, 99, 'Gast', 'Gina', 4),
                    ],
                    LegacyTable::RegularPlayers => [['LizNr' => 101, 'MaNr' => 1, 'Status' => 1]],
                    LegacyTable::Groups => [['SgNr' => 1, 'SgKat' => 'A', 'SgGruppe' => 1]],
                    LegacyTable::Teams => [
                        ['MaInd' => 1, 'MaClNr' => 1, 'MaNr' => 1, 'MaSgNr' => 1, 'MaCapt' => 1, 'MaHtNr1' => 1],
                        ['MaInd' => 2, 'MaClNr' => 2, 'MaNr' => 1, 'MaSgNr' => 1, 'MaCapt' => 0, 'MaHtNr1' => 2],
                    ],
                    LegacyTable::Events => [
                        // Postponed: EvDate1 is the date it was played (the old app's result pages show it).
                        [
                            'EvNr' => 1,
                            'EvType' => 'MM',
                            'EvDate' => '2024-10-01',
                            'EvDate1' => '2024-10-15',
                            'EvTime' => '19:30:00',
                        ],
                        // No time of its own (as mostly in the old app): the home team's hall slot start time.
                        ['EvNr' => 2, 'EvType' => 'MM', 'EvDate' => '2025-02-05', 'EvTime' => '00:00:00'],
                        ['EvNr' => 3, 'EvType' => 'MC', 'EvDate' => '2024-11-12', 'EvTime' => '19:30:00'],
                        ['EvNr' => 201, 'EvType' => 'RL', 'EvDate' => '2024-09-24', 'EvTime' => '19:30:00'],
                    ],
                    LegacyTable::LeagueMatches => [
                        // Both teams with two players (A, B – X, Y): one game not played, 3:6. With a walkover
                        // flag left over from an earlier entry (like 2025/26 match 150): the result counts.
                        self::leagueMatch(1, 1, 2, [3, 6, 7, 17], 1),
                        // The return match: Alpha did not appear.
                        self::leagueMatch(2, 2, 1, [10, 0, 30, 0], 1),
                    ],
                    LegacyTable::Games => [
                        self::game(1, 1, 'E', [101], [201], 0, 3),
                        self::game(2, 1, 'E', [102], [202], 1, 3),
                        self::game(3, 1, 'E', [102], [201], 0, 3),
                        self::game(4, 1, 'E', [101], [202], 3, 2),
                        self::game(5, 1, 'D', [101, 102], [201, 202], 0, 3),
                        self::game(9, 3, 'E', [101], [202], 3, 1),
                        self::game(10, 3, 'E', [102], [201], 3, 0),
                        self::game(11, 3, 'D', [101, 102], [201, 202], 3, 1),
                        self::game(6, 201, 'E', [101], [201], 3, 1),
                        self::game(7, 201, 'E', [102], [101], 3, 2),
                        self::game(8, 201, 'E', [201], [102], 3, 0),
                    ],
                    LegacyTable::Participants => [
                        ['TlnEvNr' => 201, 'TlnPos' => 1, 'TlnLizNr' => 101],
                        ['TlnEvNr' => 201, 'TlnPos' => 2, 'TlnLizNr' => 201],
                        ['TlnEvNr' => 201, 'TlnPos' => 3, 'TlnLizNr' => 102],
                        // Did not come: no games stored.
                        ['TlnEvNr' => 201, 'TlnPos' => 4, 'TlnLizNr' => 203],
                    ],
                    LegacyTable::CupTeams => [
                        [
                            'CMInd' => 1,
                            'CMClNr' => 1,
                            'CMMaNr' => 1,
                            'CMLiz1' => 101,
                            'CMLiz2' => 102,
                            'CMKat' => 1,
                            'CMSetz' => 1,
                        ],
                        [
                            'CMInd' => 2,
                            'CMClNr' => 2,
                            'CMMaNr' => 1,
                            'CMLiz1' => 201,
                            'CMLiz2' => 202,
                            'CMKat' => 1,
                            'CMSetz' => 2,
                        ],
                    ],
                    LegacyTable::CupMatches => [
                        // Decided after three games: games 4 and 5 were not played.
                        [
                            'MCEvNr' => 3,
                            'MCKat' => 1,
                            'MCRunde' => 1,
                            'MCMaClNr1' => 1,
                            'MCMaNr1' => 1,
                            'MCMaClNr2' => 2,
                            'MCMaNr2' => 1,
                            'MCSatz1' => 9,
                            'MCSatz2' => 2,
                            'MCPunkt1' => 3,
                            'MCPunkt2' => 0,
                        ],
                    ],
                };
                $change = $this->changes[$table->value] ?? null;

                return array_map(
                    static fn(array $values): LegacyRow => new LegacyRow($values),
                    null === $change ? $rows : $change($rows),
                );
            }

            /**
             * @return array<string, scalar>
             */
            private static function player(int $licence, int $club, string $name, string $firstName, int $class): array
            {
                return [
                    'LizNr' => $licence,
                    'ClubNr' => $club,
                    'Name' => $name,
                    'Vorname' => $firstName,
                    'SFSClass' => $class,
                    'DelFlag' => 0,
                ];
            }

            /**
             * @param array{int, int, int, int} $totals games home, away, sets home, away
             *
             * @return array<string, scalar>
             */
            private static function leagueMatch(
                int $event,
                int $homeClub,
                int $awayClub,
                array $totals,
                int $walkover,
            ): array {
                return [
                    'MMEvNr' => $event,
                    'MMMaClNr1' => $homeClub,
                    'MMMaNr1' => 1,
                    'MMMaClNr2' => $awayClub,
                    'MMMaNr2' => 1,
                    'MMStatus' => 2,
                    'MMwo' => $walkover,
                    'MMPunkt1' => $totals[0],
                    'MMPunkt2' => $totals[1],
                    'MMsatz1' => $totals[2],
                    'MMSatz2' => $totals[3],
                    'MMHtNr' => 0,
                ];
            }

            /**
             * @param list<int> $home
             * @param list<int> $away
             *
             * @return array<string, scalar>
             */
            private static function game(
                int $number,
                int $event,
                string $type,
                array $home,
                array $away,
                int $homeSets,
                int $awaySets,
            ): array {
                return [
                    'SrNr' => $number,
                    'SrEvNr' => $event,
                    'SrType' => $type,
                    'SrLiz11' => $home[0],
                    'SrLiz12' => $home[1] ?? 0,
                    'SrLiz21' => $away[0],
                    'SrLiz22' => $away[1] ?? 0,
                    'SrSatz1' => $homeSets,
                    'SrSatz2' => $awaySets,
                ];
            }
        };
    }
}
