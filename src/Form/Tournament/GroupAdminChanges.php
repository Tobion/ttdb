<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Tournament\TournamentDraw;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\AppUser;
use App\Entity\TournamentGroup;
use App\Entity\Venue;
use App\Repository\VenueRepository;
use Psr\Clock\ClockInterface;

/**
 * Applies the TK section of a tournament group's edit page (SPEC §2.3): name, evening, venue, group leader and the
 * players' statuses – recorded as a TK change, which also ends a user's 30 minutes. The caller flushes.
 */
final readonly class GroupAdminChanges
{
    public function __construct(
        private TournamentDraw $draw,
        private VenueRepository $venues,
        private ClockInterface $clock,
    ) {}

    /**
     * Venues to choose from: the active ones (as in the draw) plus the current one.
     *
     * @return list<Venue>
     */
    public function venues(TournamentGroup $group): array
    {
        $venues = $this->venues->findActiveWithClub();

        if (null !== $group->venue && !in_array($group->venue, $venues, strict: true)) {
            $venues[] = $group->venue;
        }

        return array_values($venues);
    }

    /**
     * @return bool the group is complete for the first time (no game missing any more because of a status)
     *
     * @throws \App\Domain\Tournament\TournamentImpossible without a name or date
     */
    public function apply(TournamentGroup $group, GroupAdminData $data, ?AppUser $by): bool
    {
        $completedBefore = null !== $group->completedAt || TournamentScoring::isComplete($group);
        $this->draw->rename($group, $data->name);
        $this->draw->schedule($group, $data->scheduledAt, $data->venue, $data->leader);

        foreach ($group->entries as $membership) {
            $status = $data->statuses[$membership->entry->id->toRfc4122()] ?? $membership->status;
            $group->changeStatus($membership->entry, $status);
        }

        $group->markChangedByAdmin($by, $this->clock->now());

        return !$completedBefore && TournamentScoring::isComplete($group);
    }
}
