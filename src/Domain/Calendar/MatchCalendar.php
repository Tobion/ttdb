<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

use App\Domain\Match\MatchStatus;
use App\Entity\TeamMatch;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Matches as an iCalendar feed (SPEC §2.7, M11): one event per dated match with the venue, the
 * competition, the result once known and a link to the match page. The match UUID is the event UID,
 * so subscribed calendars move rescheduled matches.
 */
final readonly class MatchCalendar
{
    /** A team match takes about two and a half hours. */
    private const string DURATION = '+150 minutes';

    public function __construct(
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {}

    /**
     * @param list<TeamMatch> $matches matches without date are left out
     */
    public function feed(string $name, array $matches, \DateTimeImmutable $now): string
    {
        $events = [];

        foreach ($matches as $match) {
            if (null === $match->scheduledAt) {
                continue;
            }

            $events[] = $this->event($match, $match->scheduledAt);
        }

        return IcsWriter::write($name, $events, $now);
    }

    private function event(TeamMatch $match, \DateTimeImmutable $start): CalendarEvent
    {
        $summary = sprintf(
            '%s – %s',
            $match->homeTeam->name ?? $this->translator->trans('cup.open'),
            $match->awayTeam->name ?? $this->translator->trans('cup.open'),
        );

        if ($match->hasResult()) {
            $summary .= sprintf(' (%d:%d)', $match->homeGames ?? 0, $match->awayGames ?? 0);
        }

        return new CalendarEvent(
            $match->id->toRfc4122(),
            $start,
            $start->modify(self::DURATION),
            $summary,
            $this->location($match),
            $this->competition($match),
            $this->urls->generate(
                'app_match_show',
                ['id' => $match->id->toRfc4122()],
                UrlGeneratorInterface::ABSOLUTE_URL,
            ),
            MatchStatus::Cancelled === $match->status,
        );
    }

    private function location(TeamMatch $match): ?string
    {
        $venue = $match->venue;

        if (null === $venue) {
            return null;
        }

        $address = $venue->address;
        $city = trim(($address->zip ?? '') . ' ' . ($address->city ?? ''));

        return implode(', ', array_filter(
            [$venue->name, $address->street, $city],
            static fn(?string $part): bool => null !== $part && '' !== $part,
        ));
    }

    /**
     * "Mannschaftsmeisterschaft, Kategorie A – Gruppe A1" or "Mannschaftscup, Kategorie A, 2. Runde".
     */
    private function competition(TeamMatch $match): string
    {
        $parts = [$match->competition->name];

        if (null !== $match->group) {
            $parts[] = $match->group->category->name . ' – ' . $match->group->name;
        }

        if (null !== $match->category) {
            $parts[] = $match->category->name;
        }

        if (null !== $match->cupRound) {
            $parts[] = $this->translator->trans('match.cup_round', ['%round%' => $match->cupRound]);
        }

        return implode(', ', $parts);
    }
}
