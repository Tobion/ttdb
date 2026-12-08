<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Domain\Competition\CompetitionType;
use App\Entity\AppUser;
use App\Entity\Club;
use App\Entity\Competition;
use App\Entity\Player;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Repository\PlayerRegistrationRepository;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Club admins register their club's players for a tournament until its deadline (SPEC §2.3); the
 * category is assigned by the classification ranges if one matches. The caller flushes.
 */
final readonly class TournamentRegistration
{
    public function __construct(
        private PlayerRegistrationRepository $registrations,
        private TournamentEntryRepository $entries,
        private CategoryAssigner $categories,
        private TournamentGroupRepository $groups,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * Players registered for the club in the tournament's season.
     *
     * @return list<Player>
     */
    public function clubPlayers(Competition $tournament, Club $club): array
    {
        return array_map(
            static fn($registration): Player => $registration->player,
            $this->registrations->findByClubAndSeason($club, $tournament->season),
        );
    }

    /**
     * Players of the club registered for the tournament's season that are not entered yet.
     *
     * @return list<Player>
     */
    public function candidates(Competition $tournament, Club $club): array
    {
        $entered = array_map(
            static fn(TournamentEntry $entry): string => $entry->player->id->toRfc4122(),
            $this->entries->findBy(['competition' => $tournament]),
        );

        return array_values(array_filter(
            $this->clubPlayers($tournament, $club),
            static fn(Player $player): bool => !in_array($player->id->toRfc4122(), $entered, strict: true),
        ));
    }

    /**
     * @param list<Player> $players of {@see candidates()}
     *
     * @return list<TournamentEntry>
     *
     * @throws TournamentImpossible
     */
    public function register(Competition $tournament, Club $club, array $players, ?AppUser $by): array
    {
        $this->assertOpen($tournament, $by);
        $candidates = array_map(
            static fn(Player $player): string => $player->id->toRfc4122(),
            $this->candidates($tournament, $club),
        );
        $created = [];

        foreach ($players as $player) {
            if (!in_array($player->id->toRfc4122(), $candidates, strict: true)) {
                throw new TournamentImpossible(
                    'not_a_candidate',
                    'The player is not registered for the club or already entered.',
                );
            }

            $entry = new TournamentEntry($tournament, $player, $this->clock->now(), $by);
            $this->categories->assign($entry);
            $this->entityManager->persist($entry);
            $created[] = $entry;
        }

        return $created;
    }

    /**
     * @throws TournamentImpossible
     */
    public function withdraw(TournamentEntry $entry, ?AppUser $by): void
    {
        $this->assertOpen($entry->competition, $by);

        if ($this->categories->isDrawn($entry->competition) && !(true === $by?->tk)) {
            throw new TournamentImpossible('drawn', 'Players cannot be withdrawn once a round is drawn.');
        }

        $groups = $this->groups->findByEntry($entry);

        // Results and points of a published round stay: such a player is excused in the round instead.
        if (array_any($groups, static fn(TournamentGroup $group): bool => $group->isPublished())) {
            throw new TournamentImpossible('played', 'The player is in a published round.');
        }

        // Out of the draft groups first, so the remaining players move up (positions = game order).
        foreach ($groups as $group) {
            $group->remove($entry);
        }

        $this->entityManager->remove($entry);
    }

    /**
     * @throws TournamentImpossible
     */
    private function assertOpen(Competition $tournament, ?AppUser $by): void
    {
        if (CompetitionType::Tournament !== $tournament->type) {
            throw new TournamentImpossible('not_a_tournament', 'Not a tournament.');
        }

        if (!(true === $by?->tk) && !$tournament->isTournamentRegistrationOpen($this->clock->now())) {
            throw new TournamentImpossible('registration_closed', 'The registration deadline has passed.');
        }
    }
}
