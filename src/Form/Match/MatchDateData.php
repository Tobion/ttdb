<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\TeamMatch;
use App\Entity\Venue;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The date and venue two teams agreed on, for a match without a date.
 */
final class MatchDateData
{
    #[Assert\NotNull(message: 'match.date_required')]
    public ?\DateTimeImmutable $scheduledAt = null;

    public ?Venue $venue = null;

    public static function forMatch(TeamMatch $match): self
    {
        $data = new self();
        $data->venue = self::usualVenue($match);

        return $data;
    }

    /**
     * The match's venue, else the home club's (first) active one, null if it has none.
     */
    public static function usualVenue(TeamMatch $match): ?Venue
    {
        return (
            $match->venue ?? array_find(
                $match->homeTeam?->club->venues->toArray() ?? [],
                static fn(Venue $venue): bool => $venue->active,
            )
        );
    }
}
