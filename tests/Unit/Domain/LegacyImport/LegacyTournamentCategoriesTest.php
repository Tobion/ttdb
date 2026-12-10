<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\LegacyImport;

use App\Domain\LegacyImport\LegacyTournamentCategories;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LegacyTournamentCategoriesTest extends TestCase
{
    private const array NAMES = ['Kategorie 1', 'Kategorie 2', 'Kategorie 3'];

    #[Test]
    public function playersWhoMetFormACategoryRankedByClassification(): void
    {
        // Strong: 1, 2, 3 (evenings 10, 11 linked by player 2); middle: 4, 5; weak: 6, 7, 8. Player 3 has
        // class 5 like the middle group's players – in those years class 5 could still be the top category.
        [$categories, $groups] = LegacyTournamentCategories::of(
            [10 => [1, 2], 11 => [2, 3], 12 => [6, 7], 13 => [4, 5], 14 => [7, 8]],
            [],
            [1 => 9, 2 => 7, 3 => 5, 4 => 5, 5 => 4, 6 => 2, 7 => 1, 8 => 0],
            self::NAMES,
            self::byClassification(...),
        );

        self::assertSame(3, $groups);
        self::assertSame(
            [
                10 => 'Kategorie 1',
                11 => 'Kategorie 1',
                12 => 'Kategorie 3',
                13 => 'Kategorie 2',
                14 => 'Kategorie 3',
            ],
            $categories,
        );
    }

    #[Test]
    public function twoGroupsAreTheTwoStrongestCategories(): void
    {
        [$categories] = LegacyTournamentCategories::of(
            [1 => [1, 2], 2 => [3, 4]],
            [],
            [1 => 2, 2 => 1, 3 => 6, 4 => 3],
            self::NAMES,
            self::byClassification(...),
        );

        self::assertSame([1 => 'Kategorie 2', 2 => 'Kategorie 1'], $categories);
    }

    #[Test]
    public function moreGroupsThanCategoriesGoByClassification(): void
    {
        // Only one round played: four evenings, nobody met twice.
        [$categories, $groups] = LegacyTournamentCategories::of(
            [1 => [1, 2], 2 => [3, 4], 3 => [5, 6], 4 => [7, 8]],
            [],
            [1 => 6, 2 => 5, 3 => 7, 4 => 8, 5 => 3, 6 => 4, 7 => 1, 8 => 2],
            self::NAMES,
            self::byClassification(...),
        );

        self::assertSame(4, $groups);
        self::assertSame([1 => 'Kategorie 1', 2 => 'Kategorie 1', 3 => 'Kategorie 2', 4 => 'Kategorie 3'], $categories);
    }

    #[Test]
    public function theFinalsStartTheCategoriesAndAPlayerWhoChangedDoesNotMergeThem(): void
    {
        // Round 1: 10 (strong), 11 (middle, with player 9), 12 (weak); round 2: 13 (middle), 14 (weak, with
        // player 9 again); finals 20, 21, 22. Player 9 links middle and weak, but most players decide.
        [$categories, $groups] = LegacyTournamentCategories::of(
            [
                10 => [1, 2, 3],
                11 => [4, 5, 9],
                12 => [6, 7, 8],
                13 => [4, 5, 10],
                14 => [6, 7, 9],
                20 => [1, 2],
                21 => [4, 5],
                22 => [6, 7, 9],
            ],
            [20, 21, 22],
            [1 => 9, 2 => 8, 3 => 7, 4 => 4, 5 => 3, 6 => 2, 7 => 1, 8 => 1, 9 => 2, 10 => 4],
            self::NAMES,
            self::byClassification(...),
        );

        self::assertSame(3, $groups);
        self::assertSame(
            [
                10 => 'Kategorie 1',
                11 => 'Kategorie 2',
                12 => 'Kategorie 3',
                13 => 'Kategorie 2',
                14 => 'Kategorie 3',
                20 => 'Kategorie 1',
                21 => 'Kategorie 2',
                22 => 'Kategorie 3',
            ],
            $categories,
        );
    }

    private static function byClassification(int $classification): string
    {
        return match (true) {
            $classification >= 5 => 'Kategorie 1',
            $classification >= 3 => 'Kategorie 2',
            default => 'Kategorie 3',
        };
    }
}
