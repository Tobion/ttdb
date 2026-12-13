<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/**
 * Input of {@see RatingCloseCommand}.
 */
final class RatingCloseInput
{
    #[Argument(description: 'Slug of the last season to close (its region), e.g. zh-2025-26')]
    public string $until;

    #[Option(description: 'Only freeze the ratings, do not compute classifications for the next season')]
    public bool $freezeOnly = false;
}
