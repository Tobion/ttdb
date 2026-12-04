<?php

declare(strict_types=1);

namespace App\Domain\Match;

enum GameType: string
{
    case Single = 'single';
    case Double = 'double';

    public function playersPerSide(): int
    {
        return self::Single === $this ? 1 : 2;
    }
}
