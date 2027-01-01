<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Domain\Competition\CompetitionType;
use App\Entity\AppUser;
use App\Entity\Competition;
use App\Entity\Person;
use App\Entity\Region;
use App\Entity\Season;
use App\Entity\TeamMatch;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The user who entered a report may change it for 30 minutes (SPEC §2.2.3).
 */
final class MatchAmendWindowTest extends TestCase
{
    #[Test]
    public function onlyTheUserWhoEnteredItWithin30Minutes(): void
    {
        $match = self::match();
        $user = self::user();
        $match->markEntered($user, new \DateTimeImmutable('2027-09-07 23:00'));

        self::assertEquals(new \DateTimeImmutable('2027-09-07 23:30'), $match->amendableUntil());
        self::assertTrue($match->isAmendableBy($user, new \DateTimeImmutable('2027-09-07 23:29:59')));
        self::assertFalse($match->isAmendableBy($user, new \DateTimeImmutable('2027-09-07 23:30')));
        self::assertFalse($match->isAmendableBy(self::user(), new \DateTimeImmutable('2027-09-07 23:10')));
    }

    #[Test]
    public function notWithoutEntryOrOnceTheTkChangedIt(): void
    {
        $match = self::match();
        $user = self::user();
        self::assertNull($match->amendableUntil(), 'Nothing entered');

        $match->markEntered(null, new \DateTimeImmutable('2027-09-07 23:00'));
        self::assertNull($match->amendableUntil(), 'Entered by a user that was deleted (or the import)');

        // A TK change before the entry (e.g. the venue) doesn't count.
        $match->markChangedByAdmin(self::user(), new \DateTimeImmutable('2027-09-01 10:00'));
        $match->markEntered($user, new \DateTimeImmutable('2027-09-07 23:00'));
        self::assertTrue($match->isAmendableBy($user, new \DateTimeImmutable('2027-09-07 23:05')));

        $match->markChangedByAdmin(self::user(), new \DateTimeImmutable('2027-09-07 23:00'));
        self::assertNull($match->amendableUntil());
        self::assertFalse($match->isAmendableBy($user, new \DateTimeImmutable('2027-09-07 23:05')));
    }

    private static function match(): TeamMatch
    {
        $season = new Season(
            new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh'),
            2027,
            new \DateTimeImmutable('2027-08-01'),
            new \DateTimeImmutable('2028-06-30'),
        );

        return new TeamMatch(
            new Competition($season, CompetitionType::League, 'Meisterschaft', 'Meisterschaft'),
            null,
            null,
        );
    }

    private static function user(): AppUser
    {
        return new AppUser(new Person('Anna', 'Muster'), sprintf('anna%s@example.com', bin2hex(random_bytes(3))));
    }
}
