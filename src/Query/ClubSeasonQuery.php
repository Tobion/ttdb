<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Competition\CompetitionType;
use App\Domain\Player\CurrentClassification;
use App\Entity\Club;
use App\Entity\ClubAdmin;
use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Season;
use App\Entity\Team;
use App\Entity\TournamentEntry;
use App\Entity\Venue;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\TeamRepository;
use App\Repository\TournamentEntryRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Club page: contacts (club admins), active venues, and the teams and players of a season.
 */
final readonly class ClubSeasonQuery
{
    public function __construct(
        private TeamRepository $teams,
        private PlayerRegistrationRepository $registrations,
        private CurrentClassification $classifications,
        private EntityManagerInterface $entityManager,
        private TournamentEntryRepository $entries,
    ) {}

    /**
     * @return list<Person> the club's club admins
     */
    public function contacts(Club $club): array
    {
        $admins = $this->entityManager->getRepository(ClubAdmin::class)->findBy(['club' => $club]);
        $persons = array_map(static fn(ClubAdmin $admin): Person => $admin->user->person, $admins);
        usort($persons, static fn(Person $a, Person $b): int => $a->sortName <=> $b->sortName);

        return $persons;
    }

    /**
     * @return list<Venue> active venues by name
     */
    public function venues(Club $club): array
    {
        $venues = array_values(array_filter($club->venues->toArray(), static fn(Venue $venue): bool => $venue->active));
        usort($venues, static fn(Venue $a, Venue $b): int => $a->name <=> $b->name);

        return $venues;
    }

    /**
     * @return list<Team> league teams first, by number
     */
    public function teams(Club $club, Season $season): array
    {
        return $this->teams->findByClubAndSeason($club, $season);
    }

    /**
     * Registered players of the season with classification, the league and cup teams they are regular players
     * of and their tournament entries (RLT category); strongest first (highest classification), players without
     * classification last, then by name.
     *
     * @param list<Team> $teams the club's teams of the season
     *
     * @return list<array{player: Player, classification: ?\App\Entity\Classification, league: list<Team>, cup: list<Team>, entries: list<TournamentEntry>}>
     */
    public function players(Club $club, Season $season, array $teams): array
    {
        $rows = [];
        $registrations = $this->registrations->findByClubAndSeason($club, $season);
        $classifications = $this->classifications->ofPlayers(
            array_map(static fn($registration): Player => $registration->player, $registrations),
            $season,
        );

        $entries = $this->entries->findBySeasonForPlayers($season, array_map(
            static fn($registration): Player => $registration->player,
            $registrations,
        ));

        foreach ($registrations as $registration) {
            $player = $registration->player;
            $regular = array_values(array_filter($teams, static fn(Team $team): bool => in_array(
                $player,
                $team->players(),
                strict: true,
            )));
            $rows[] = [
                'player' => $player,
                'classification' => $classifications[$player->id->toRfc4122()] ?? null,
                'league' => array_values(array_filter(
                    $regular,
                    static fn(Team $team): bool => CompetitionType::League === $team->competition->type,
                )),
                'cup' => array_values(array_filter(
                    $regular,
                    static fn(Team $team): bool => CompetitionType::Cup === $team->competition->type,
                )),
                'entries' => $entries[$player->id->toRfc4122()] ?? [],
            ];
        }

        // Registrations come sorted by name: usort is stable, so equal classifications keep that order.
        usort(
            $rows,
            static fn(array $a, array $b): int => (
                ($b['classification']->value ?? -1) <=> ($a['classification']->value ?? -1)
            ),
        );

        return $rows;
    }
}
