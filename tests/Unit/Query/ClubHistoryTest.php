<?php

declare(strict_types=1);

namespace App\Tests\Unit\Query;

use App\Entity\Region;
use App\Entity\Season;
use App\Query\ClubHistory;
use App\Query\ClubHistoryCell;
use App\Query\ClubHistoryQuery;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ClubHistoryTest extends TestCase
{
    #[Test]
    public function movesCompareCategoryLettersAcrossCompetitionsAndPhases(): void
    {
        self::assertSame([1, 3, 4], [
            ClubHistoryQuery::level('A'),
            ClubHistoryQuery::level('C'),
            ClubHistoryQuery::level('D'),
        ]);

        $seasons = ClubHistory::withMoves([
            // newest first: 2010/11, then 2009/10 with a second phase, then 2008/09
            ['season' => self::season(2010), 'teams' => [3 => [self::cell('B')], 5 => [self::cell('D')]]],
            [
                'season' => self::season(2009),
                'teams' => [3 => [self::cell('C'), self::cell('C')], 5 => [self::cell('C'), self::cell('D')]],
            ],
            ['season' => self::season(2008), 'teams' => [3 => [self::cell('C')], 5 => [self::cell('C')]]],
        ]);

        self::assertSame('up', $seasons[1]['teams'][3][1]->move, 'C in the second phase, B the next season');
        self::assertNull($seasons[1]['teams'][3][0]->move, 'only the last phase is compared');
        self::assertNull($seasons[1]['teams'][5][1]->move, 'D in the second phase, D the next season');
        self::assertNull($seasons[2]['teams'][3][0]->move, 'C, then C in the first phase of the next season');
    }

    private static function season(int $year): Season
    {
        return new Season(
            self::region(),
            $year,
            new \DateTimeImmutable($year . '-08-01'),
            new \DateTimeImmutable(($year + 1) . '-05-31'),
        );
    }

    private static function cell(string $category): ClubHistoryCell
    {
        return new ClubHistoryCell('team', null, $category, ClubHistoryQuery::level($category), null, false);
    }

    private static function region(): Region
    {
        return new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh');
    }
}
