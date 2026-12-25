<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\TeamMatch;
use App\Entity\Venue;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The date and venue two cup teams agreed on; the current ones, else the home club's venue to start with.
 */
final class MatchDateData
{
    #[Assert\NotNull(message: 'match.date_required')]
    public ?\DateTimeImmutable $scheduledAt = null;

    public ?Venue $venue = null;

    public static function forMatch(TeamMatch $match): self
    {
        $data = new self();
        $data->scheduledAt = $match->scheduledAt;
        $data->venue = null === $match->scheduledAt ? self::homeVenue($match) : $match->venue;

        return $data;
    }

    /**
     * The home club's (first) active venue, null if it has none.
     */
    public static function homeVenue(TeamMatch $match): ?Venue
    {
        return array_find(
            $match->homeTeam?->club->venues->toArray() ?? [],
            static fn(Venue $venue): bool => $venue->active,
        );
    }
}
