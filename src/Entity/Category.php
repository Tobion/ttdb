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
 * Strength category (Stärkeklasse, WR 11), e.g. "Kategorie A"; the name is the displayed label. League
 * categories contain one or more groups. Sorted by strength (sort 1 = strongest).
 */
#[ORM\Entity]
#[Auditable]
final class Category
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'categories')]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Competition $competition;

    #[ORM\Column(length: 50)]
    public private(set) string $name;

    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $sort;

    /** Cup: the bracket of this category is public (until then a draft only the TK sees). */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $bracketPublishedAt = null;

    /** @var Collection<int, MatchGroup> */
    #[ORM\OneToMany(targetEntity: MatchGroup::class, mappedBy: 'category')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    public private(set) Collection $groups;

    public function __construct(Competition $competition, string $name, int $sort)
    {
        $this->id = Uuid::v7();
        $this->competition = $competition;
        $this->groups = new ArrayCollection();
        $this->change($name, $sort);
    }

    public function publishBracket(\DateTimeImmutable $at): void
    {
        $this->bracketPublishedAt ??= $at;
    }

    public function isBracketPublished(): bool
    {
        return null !== $this->bracketPublishedAt;
    }

    public function change(string $name, int $sort): void
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException('A category needs a name.');
        }

        $this->name = $name;
        $this->sort = $sort;
    }
}
