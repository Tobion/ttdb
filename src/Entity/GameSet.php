<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Ball points of one set of a game (only stored when entered; validated by {@see \App\Domain\Match\SetScore}).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'game_set_number', columns: ['game_id', 'number'])]
#[Auditable]
final class GameSet
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /**
     * @internal created by {@see Game}
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'sets')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Game $game,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $number,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $homePoints,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $awayPoints,
    ) {
        $this->id = Uuid::v7();
    }

    /**
     * @internal use {@see TeamMatch::recordGame()}
     */
    public function changePoints(int $homePoints, int $awayPoints): void
    {
        $this->homePoints = $homePoints;
        $this->awayPoints = $awayPoints;
    }
}
