<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Strength category (Stärkeklasse, WR 11): league A, B, C, …; cup A and B. League categories contain
 * one or more groups.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'category_competition_code', columns: ['competition_id', 'code'])]
#[Auditable]
final class Category
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'categories')]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Competition $competition;

    /** "A", "B", … */
    #[ORM\Column(length: 5)]
    public private(set) string $code;

    #[ORM\Column(length: 50)]
    public private(set) string $name;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $sort;

    /** @var Collection<int, MatchGroup> */
    #[ORM\OneToMany(targetEntity: MatchGroup::class, mappedBy: 'category')]
    #[ORM\OrderBy(['code' => 'ASC'])]
    public private(set) Collection $groups;

    public function __construct(Competition $competition, string $code, string $name, int $sort)
    {
        $this->id = Uuid::v7();
        $this->competition = $competition;
        $this->groups = new ArrayCollection();
        $this->change($code, $name, $sort);
    }

    public function change(string $code, string $name, int $sort): void
    {
        $code = strtoupper(trim($code));
        $name = trim($name);

        if ('' === $code || '' === $name) {
            throw new \InvalidArgumentException('A category needs a code and a name.');
        }

        $this->code = $code;
        $this->name = $name;
        $this->sort = $sort;
    }
}
