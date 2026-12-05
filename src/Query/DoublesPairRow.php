<?php

declare(strict_types=1);

namespace App\Query;

use App\Entity\Player;

final readonly class DoublesPairRow
{
    public function __construct(
        public Player $player1,
        public Player $player2,
        public int $played,
        public int $won,
        public int $lost,
    ) {}

    public function label(): string
    {
        return $this->player1->person->sortName . ' / ' . $this->player2->person->sortName;
    }
}
