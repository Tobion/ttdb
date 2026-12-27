<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Cup\CupMatchNames;
use App\Domain\Match\Side;
use App\Entity\TeamMatch;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Attribute\AsTwigFunction;

final readonly class CupFunctions
{
    public function __construct(
        private CupMatchNames $names,
    ) {}

    /**
     * "Final", "Halbfinal", … of a cup match in a bracket, else null.
     */
    #[AsTwigFunction('cup_round_name')]
    public function roundName(TeamMatch $match): ?TranslatableMessage
    {
        return $this->names->round($match);
    }

    /**
     * "Sieger Halbfinal 1" for a side ("home" or "away") whose team is not known yet, else null.
     */
    #[AsTwigFunction('cup_open_team')]
    public function openTeam(TeamMatch $match, string $side): ?TranslatableMessage
    {
        return $this->names->openTeam($match, Side::from($side));
    }
}
