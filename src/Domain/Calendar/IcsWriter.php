<?php

declare(strict_types=1);

namespace App\Domain\Calendar;

/**
 * Writes an iCalendar feed (RFC 5545): CRLF line ends, text escaping, lines folded at 75 octets
 * without splitting UTF-8 characters. Times are written in UTC, so no VTIMEZONE is needed; calendar
 * apps show them in local time (Europe/Zurich).
 */
final class IcsWriter
{
    private const int MAX_OCTETS = 75;

    /**
     * @param list<CalendarEvent> $events
     */
    public static function write(string $name, array $events, \DateTimeImmutable $stamp): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//SFFS Tischtennis Region Zürich//Resultatdienst//DE',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escape($name),
            'X-WR-TIMEZONE:Europe/Zurich',
            'REFRESH-INTERVAL;VALUE=DURATION:PT6H',
            'X-PUBLISHED-TTL:PT6H',
        ];

        foreach ($events as $event) {
            $lines = [...$lines, ...self::event($event, $stamp)];
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    public static function escape(string $text): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);
    }

    /**
     * Splits a content line into lines of at most 75 octets; continuation lines start with a space.
     */
    public static function fold(string $line): string
    {
        $folded = [];
        $current = '';
        $limit = self::MAX_OCTETS;

        foreach (mb_str_split($line, encoding: 'UTF-8') as $character) {
            if ((strlen($current) + strlen($character)) > $limit) {
                $folded[] = $current;
                $current = '';
                // The leading space of a continuation line counts towards its 75 octets.
                $limit = self::MAX_OCTETS - 1;
            }

            $current .= $character;
        }

        $folded[] = $current;

        return implode("\r\n ", $folded);
    }

    /**
     * @return list<string>
     */
    private static function event(CalendarEvent $event, \DateTimeImmutable $stamp): array
    {
        $lines = [
            'BEGIN:VEVENT',
            'UID:' . $event->uid,
            'DTSTAMP:' . self::utc($stamp),
            'DTSTART:' . self::utc($event->start),
            'DTEND:' . self::utc($event->end),
            'SUMMARY:' . self::escape($event->summary),
        ];

        if (null !== $event->location) {
            $lines[] = 'LOCATION:' . self::escape($event->location);
        }

        if (null !== $event->description) {
            $lines[] = 'DESCRIPTION:' . self::escape($event->description);
        }

        if (null !== $event->url) {
            $lines[] = 'URL:' . $event->url;
        }

        $lines[] = 'STATUS:' . ($event->cancelled ? 'CANCELLED' : 'CONFIRMED');
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    private static function utc(\DateTimeImmutable $time): string
    {
        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }
}
