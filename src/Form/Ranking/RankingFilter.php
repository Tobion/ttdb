<?php

declare(strict_types=1);

namespace App\Form\Ranking;

use App\Entity\Club;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * GET filter of the Elo ranking.
 */
final class RankingFilter
{
    public const array SORTS = ['elo', 'trend', 'singles'];

    public ?Club $club = null;

    #[Assert\Length(max: 50)]
    public ?string $name = null;

    /** also players who did not play in the current or the previous season */
    public bool $inactive = false;

    #[Assert\Choice(choices: self::SORTS)]
    public string $sort = 'elo';
}
