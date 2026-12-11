<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\EloRangeRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * One row of a season's Elo range table (SPEC §2.5, modelled on the STT table): the lowest Elo of the
 * classification (none for the lowest one; the upper bound is the next classification's minimum − 1) and
 * the starting Elo of players entering with it. A season without a table uses the newest earlier one,
 * see {@see \App\Domain\Rating\EloRangeTables}.
 */
#[ORM\Entity(repositoryClass: EloRangeRepository::class)]
#[ORM\UniqueConstraint(name: 'elo_range_season_classification', columns: ['season_id', 'classification'])]
#[Auditable]
final class EloRange
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Season $season,
        #[ORM\Column(type: Types::SMALLINT)]
        public private(set) int $classification,
        #[ORM\Column(nullable: true)]
        public private(set) ?int $minElo,
        #[ORM\Column]
        public private(set) int $startingElo,
    ) {
        if ($classification < Classification::MIN_VALUE || $classification > Classification::MAX_VALUE) {
            throw new \InvalidArgumentException(sprintf('No classification %d.', $classification));
        }

        $this->id = Uuid::v7();
        $this->change($minElo, $startingElo);
    }

    public function change(?int $minElo, int $startingElo): void
    {
        if (null !== $minElo && $startingElo < $minElo) {
            throw new \InvalidArgumentException('The starting Elo must not be below the minimum.');
        }

        $this->minElo = $minElo;
        $this->startingElo = $startingElo;
    }
}
