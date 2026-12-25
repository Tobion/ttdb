<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\Club;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use App\Repository\VenueRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The venues to choose from for a match, by the teams or the TK ({@see MatchVenueField}): all active ones, in groups – the home club's first, then the away
 * club's, then the others by club. The match's current venue is always included.
 */
final readonly class MatchVenueChoices
{
    public function __construct(
        private VenueRepository $venues,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @return list<Venue> in the order of the groups
     */
    public function forMatch(TeamMatch $match): array
    {
        $venues = $this->venues->findActiveWithClub();

        if (null !== $match->venue && !in_array($match->venue, $venues, strict: true)) {
            $venues[] = $match->venue;
        }

        usort(
            $venues,
            static fn(Venue $a, Venue $b): int => (
                [self::rank($a, $match), $a->club->shortName, $a->name] <=> [
                    self::rank($b, $match),
                    $b->club->shortName,
                    $b->name,
                ]
            ),
        );

        return $venues;
    }

    /**
     * The group's label: the club of a team, else "Weitere Spiellokale".
     */
    public function group(Venue $venue, TeamMatch $match): string
    {
        return 2 === self::rank($venue, $match)
            ? $this->translator->trans('match.date.other_venues')
            : $venue->club->shortName;
    }

    private static function rank(Venue $venue, TeamMatch $match): int
    {
        return match (true) {
            self::isOf($venue, $match->homeTeam?->club) => 0,
            self::isOf($venue, $match->awayTeam?->club) => 1,
            default => 2,
        };
    }

    private static function isOf(Venue $venue, ?Club $club): bool
    {
        return true === $club?->id->equals($venue->club->id);
    }
}
