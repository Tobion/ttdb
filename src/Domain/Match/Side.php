<?php

declare(strict_types=1);

namespace App\Domain\Match;

enum Side: string
{
    case Home = 'home';
    case Away = 'away';

    public function opponent(): self
    {
        return self::Home === $this ? self::Away : self::Home;
    }
}
