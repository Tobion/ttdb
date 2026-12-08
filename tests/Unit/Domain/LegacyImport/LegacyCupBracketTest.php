<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\LegacyImport;

use App\Domain\LegacyImport\LegacyCupBracket;
use App\Domain\LegacyImport\LegacyCupMatch;
use App\Domain\LegacyImport\LegacyCupPlacement;
use App\Domain\Match\Side;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Cup matches of the old app placed by the seeds of their teams (bracket of 8: first round slots
 * 1–8, 4–5, 3–6, 2–7 from the top).
 */
final class LegacyCupBracketTest extends TestCase
{
    #[Test]
    public function fiveTeamsWithWalkoverFinalAndThirdPlace(): void
    {
        // Like Kategorie A 2025/26: 4 vs 5 by walkover (0:0), semi-finals, final and match for 3rd place.
        $placements = LegacyCupBracket::place(5, [
            new LegacyCupMatch(301, 5, 4, 0, 0),
            new LegacyCupMatch(302, 4, 1, 1, 3),
            new LegacyCupMatch(303, 3, 2, 4, 1),
            new LegacyCupMatch(304, 3, 1, 1, 2),
            new LegacyCupMatch(305, 4, 2, 2, 3),
        ]);

        self::assertEquals(new LegacyCupPlacement(1, 1, Side::Away, true), $placements[301]);
        self::assertEquals(new LegacyCupPlacement(2, 0, Side::Away, false), $placements[302]);
        self::assertEquals(new LegacyCupPlacement(2, 1, Side::Home, false), $placements[303]);
        self::assertEquals(new LegacyCupPlacement(3, 0, Side::Away, false), $placements[304], 'final');
        self::assertEquals(new LegacyCupPlacement(3, 1, Side::Away, false), $placements[305], 'match for 3rd place');
    }

    #[Test]
    public function qualifyingMatchesComeBeforeTheRoundOfSixteen(): void
    {
        // 18 teams: bracket of 32, seeds 16–17 and 15–18 play first (the old app called both "round 1").
        $placements = LegacyCupBracket::place(18, [
            new LegacyCupMatch(311, 17, 16, 3, 2),
            new LegacyCupMatch(313, 17, 1, 2, 3),
        ]);

        self::assertSame([1, 1], [$placements[311]->round, $placements[311]->slot]);
        self::assertSame([2, 0], [$placements[313]->round, $placements[313]->slot]);
    }

    #[Test]
    public function pairingsFilledInAheadWereNotPlayed(): void
    {
        // Like 2026/27: the old app filled in the expected pairings of all rounds as 0:0.
        $placements = LegacyCupBracket::place(8, [
            new LegacyCupMatch(301, 8, 1, 0, 0),
            new LegacyCupMatch(305, 4, 1, 0, 0),
            new LegacyCupMatch(307, 2, 1, 0, 0),
        ]);

        self::assertNull($placements[301]->winner);
        self::assertNull($placements[305]->winner);
        self::assertEquals(new LegacyCupPlacement(3, 0, null, false), $placements[307]);
    }

    #[Test]
    public function matchesOfUnknownSeedsAreLeftOut(): void
    {
        self::assertSame([], LegacyCupBracket::place(4, [new LegacyCupMatch(301, 0, 1, 3, 0)]));
    }
}
