<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Calendar;

use App\Domain\Calendar\CalendarEvent;
use App\Domain\Calendar\IcsWriter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IcsWriterTest extends TestCase
{
    #[Test]
    public function writesEventsInUtcWithCrlf(): void
    {
        $zurich = new \DateTimeZone('Europe/Zurich');
        $ics = IcsWriter::write(
            'Heim 1',
            [
                new CalendarEvent(
                    'match-1',
                    new \DateTimeImmutable('2027-09-07 20:00', $zurich),
                    new \DateTimeImmutable('2027-09-07 22:30', $zurich),
                    'Heim 1 – Gast 1',
                    'Halle, Strasse 1, 8000 Zürich',
                    url: 'https://example.com/match/1',
                    cancelled: true,
                ),
                new CalendarEvent(
                    'match-2',
                    new \DateTimeImmutable('2027-12-07 20:00', $zurich),
                    new \DateTimeImmutable('2027-12-07 22:30', $zurich),
                    'Gast 1 – Heim 1',
                ),
            ],
            new \DateTimeImmutable('2027-09-01 12:00:00', $zurich),
        );

        self::assertStringStartsWith("BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics);
        self::assertStringEndsWith("END:VCALENDAR\r\n", $ics);
        self::assertStringNotContainsString("\n\n", str_replace("\r\n", "\n", $ics));
        self::assertStringContainsString("DTSTART:20270907T180000Z\r\n", $ics, 'summer time: UTC+2');
        self::assertStringContainsString("DTSTART:20271207T190000Z\r\n", $ics, 'winter time: UTC+1');
        self::assertStringContainsString("DTSTAMP:20270901T100000Z\r\n", $ics);
        self::assertStringContainsString("LOCATION:Halle\\, Strasse 1\\, 8000 Zürich\r\n", $ics);
        self::assertStringContainsString("STATUS:CANCELLED\r\n", $ics);
        self::assertSame(2, substr_count($ics, 'BEGIN:VEVENT'));
    }

    #[Test]
    public function escapesText(): void
    {
        self::assertSame('a\\\\b\;c\\,d\\ne', IcsWriter::escape("a\\b;c,d\ne"));
    }

    #[Test]
    public function foldsLongLinesAt75OctetsWithoutSplittingCharacters(): void
    {
        $line = 'DESCRIPTION:' . str_repeat('ä', 100);

        $folded = IcsWriter::fold($line);

        $lines = explode("\r\n", $folded);
        self::assertGreaterThan(1, count($lines));

        foreach ($lines as $index => $part) {
            self::assertLessThanOrEqual(75, strlen($part));
            self::assertTrue(mb_check_encoding($part, 'UTF-8'), 'no UTF-8 character split');

            if ($index > 0) {
                self::assertStringStartsWith(' ', $part);
            }
        }

        $unfolded = str_replace("\r\n ", '', $folded);
        self::assertSame($line, $unfolded);
        self::assertSame('SUMMARY:kurz', IcsWriter::fold('SUMMARY:kurz'));
    }
}
