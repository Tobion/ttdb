<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use App\Domain\Tournament\EntryStatus;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\Venue;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * TK settings of a published tournament group: name, evening, venue, group leader and the players' statuses.
 */
final class GroupAdminData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: TournamentGroup::MAX_NAME_LENGTH)]
    public string $name = '';

    /** A published group always has a date (SPEC §2.3). */
    #[Assert\NotNull(message: 'tournament.date_required')]
    public ?\DateTimeImmutable $scheduledAt = null;

    public ?Venue $venue = null;

    public ?TournamentEntry $leader = null;

    /** @var array<string, EntryStatus> by entry id */
    public array $statuses = [];

    public static function fromGroup(TournamentGroup $group): self
    {
        $data = new self();
        $data->name = $group->name;
        $data->scheduledAt = $group->scheduledAt;
        $data->venue = $group->venue;
        $data->leader = $group->leader;

        foreach ($group->entries as $membership) {
            $data->statuses[$membership->entry->id->toRfc4122()] = $membership->status;
        }

        return $data;
    }
}
