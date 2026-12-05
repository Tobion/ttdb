<?php

declare(strict_types=1);

namespace App\Form\Schedule;

use App\Entity\Category;
use App\Entity\Club;
use App\Entity\Team;

/**
 * Filters of the season schedule (`?club=…&team=…&category=…&from=…&to=…`).
 */
final class ScheduleFilter
{
    public ?Club $club = null;

    public ?Team $team = null;

    public ?Category $category = null;

    public ?\DateTimeImmutable $from = null;

    public ?\DateTimeImmutable $to = null;
}
