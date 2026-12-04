<?php

declare(strict_types=1);

namespace App\Domain\Season;

final class NoCurrentSeason extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('No season is marked as the current one.');
    }
}
