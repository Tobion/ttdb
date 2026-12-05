<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Club\ClubLogoStorage;
use App\Entity\Club;
use Twig\Attribute\AsTwigFunction;

final readonly class ClubFunctions
{
    public function __construct(
        private ClubLogoStorage $logos,
    ) {}

    #[AsTwigFunction('club_logo_url')]
    public function logoUrl(Club $club): ?string
    {
        return $this->logos->url($club);
    }
}
