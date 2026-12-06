<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Person;
use App\Entity\Player;
use App\Repository\PlayerRepository;
use Twig\Attribute\AsTwigFunction;

final readonly class PlayerFunctions
{
    public function __construct(
        private PlayerRepository $players,
    ) {}

    /**
     * The player record of a person, null for persons who don't play (e.g. TK members, club admins).
     */
    #[AsTwigFunction('player_of')]
    public function playerOf(Person $person): ?Player
    {
        return $this->players->findOneBy(['person' => $person]);
    }
}
