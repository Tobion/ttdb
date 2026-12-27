<?php

declare(strict_types=1);

namespace App\Domain\Cup;

use App\Entity\Team;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Where a team of a cup match still comes from (its place is not decided yet): the winner (or, for 3rd place, the
 * loser) of an earlier match – "Sieger Viertelfinal" – and that match's two teams once both are known.
 */
final readonly class BracketOrigin
{
    /**
     * @param int $number position of the earlier match in its round, from the top of the bracket (1 = first)
     * @param list<Team> $teams the earlier match's two teams, empty while one of them is not known yet
     */
    public function __construct(
        public TranslatableMessage $label,
        public int $number,
        public array $teams,
    ) {}
}
