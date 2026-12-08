<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\LegacyImport;

use App\Domain\LegacyImport\EveningRounds;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EveningRoundsTest extends TestCase
{
    #[Test]
    public function roundsFollowFromTheDatesNotTheEventNumbers(): void
    {
        // Numbered in blocks of 10 (like 2024/25), rounds in September, November, January and March.
        $rounds = new EveningRounds([
            201 => new \DateTimeImmutable('2024-09-24 19:30'),
            208 => new \DateTimeImmutable('2024-09-26 19:30'),
            211 => new \DateTimeImmutable('2024-11-20 19:30'),
            221 => new \DateTimeImmutable('2025-01-22 19:30'),
            227 => new \DateTimeImmutable('2025-01-21 19:30'),
            231 => new \DateTimeImmutable('2025-03-06 19:30'),
        ], 4);

        self::assertSame([201 => 1, 208 => 1, 211 => 2, 221 => 3, 227 => 3, 231 => 4], $rounds->roundOf);
        self::assertSame(4, $rounds->periods);
    }

    #[Test]
    public function aSeasonInProgressHasFewerRounds(): void
    {
        $rounds = new EveningRounds([
            201 => new \DateTimeImmutable('2026-09-22'),
            221 => new \DateTimeImmutable('2026-11-18'),
        ], 4);

        self::assertSame([201 => 1, 221 => 2], $rounds->roundOf);
    }

    #[Test]
    public function anEveningWithoutDateBelongsToThePreviousRound(): void
    {
        $rounds = new EveningRounds([
            201 => new \DateTimeImmutable('2025-09-23'),
            221 => new \DateTimeImmutable('2025-11-18'),
            222 => null,
        ], 4);

        self::assertSame([201 => 1, 221 => 2, 222 => 2], $rounds->roundOf);
    }

    #[Test]
    public function laterPeriodsArePutIntoTheLastRound(): void
    {
        $rounds = new EveningRounds([
            1 => new \DateTimeImmutable('2025-09-01'),
            2 => new \DateTimeImmutable('2025-10-01'),
            3 => new \DateTimeImmutable('2025-11-01'),
        ], 2);

        self::assertSame([1 => 1, 2 => 2, 3 => 2], $rounds->roundOf);
        self::assertSame(3, $rounds->periods);
    }
}
