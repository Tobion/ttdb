<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Domain\Schedule\VenueOccupancy;
use App\Entity\MatchDateOption;
use App\Entity\MatchDateProposal;
use App\Entity\Player;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use Symfony\Component\Translation\TranslatableMessage;

use function Symfony\Component\Translation\t;

/**
 * What speaks against the dates of a proposal (SPEC §2.4): the deadline of the round, blocked dates, a full venue, other matches of the players on
 * the same day. For information only.
 */
final readonly class MatchDateWarnings
{
    public function __construct(
        private TeamMatchRepository $matches,
    ) {}

    /**
     * @return array<string, list<TranslatableMessage>> by option id (RFC 4122)
     */
    public function of(MatchDateProposal $proposal): array
    {
        $match = $proposal->match;
        $players = [...($match->homeTeam?->players() ?? []), ...($match->awayTeam?->players() ?? [])];
        $occupancy = $this->matches->venueOccupancy();
        $warnings = [];

        foreach ($proposal->options as $option) {
            $warnings[$option->id->toRfc4122()] = [
                ...self::deadline($match, $option),
                ...self::blockedDates($match, $option),
                ...self::venue($match, $option, $occupancy),
                ...$this->otherMatches($match, $option, $players),
            ];
        }

        return $warnings;
    }

    /**
     * @return list<TranslatableMessage>
     */
    private static function deadline(TeamMatch $match, MatchDateOption $option): array
    {
        return (
            $match->isAfterDeadline($option->startsAt)
                ? [t('match.proposal.warning.after_deadline', ['%date%' => $match->playBy()?->format('d.m.Y')])]
                : []
        );
    }

    /**
     * @return list<TranslatableMessage>
     */
    private static function blockedDates(TeamMatch $match, MatchDateOption $option): array
    {
        $warnings = [];

        foreach ($match->competition->season->blockedDates as $blocked) {
            if (!$blocked->contains($option->startsAt)) {
                continue;
            }

            $warnings[] = t('match.proposal.warning.blocked', ['%reason%' => $blocked->reason]);
        }

        return $warnings;
    }

    /**
     * @return list<TranslatableMessage>
     */
    private static function venue(TeamMatch $match, MatchDateOption $option, VenueOccupancy $occupancy): array
    {
        $venue = $option->venue;

        if (null === $venue) {
            return [];
        }

        // The match itself, when only its time changes, doesn't take a place away.
        $own =
            true === $match->venue?->id->equals($venue->id)
            && $match->scheduledAt?->format('Y-m-d') === $option->startsAt->format('Y-m-d');

        return (
            ($occupancy->count($venue, $option->startsAt) - ($own ? 1 : 0)) < $venue->maxParallelMatches
                ? []
                : [t('match.proposal.warning.venue_full', ['%venue%' => $venue->name])]
        );
    }

    /**
     * @param list<Player> $players
     *
     * @return list<TranslatableMessage>
     */
    private function otherMatches(TeamMatch $match, MatchDateOption $option, array $players): array
    {
        $day = $option->startsAt->setTime(hour: 0, minute: 0);
        $warnings = [];

        foreach ($this->matches->findOfPlayersBetween($players, $day, $day->modify('+1 day')) as $other) {
            if ($other->id->equals($match->id)) {
                continue;
            }

            $names = [];

            foreach ($players as $player) {
                if (
                    !(
                        true === $other->homeTeam?->hasPlayer($player->person)
                        || true === $other->awayTeam?->hasPlayer($player->person)
                    )
                ) {
                    continue;
                }

                $names[] = $player->person->fullName;
            }

            $warnings[] = t('match.proposal.warning.other_match', [
                '%players%' => implode(', ', $names),
                '%match%' => sprintf('%s – %s', $other->homeTeam?->name, $other->awayTeam?->name),
            ]);
        }

        return $warnings;
    }
}
