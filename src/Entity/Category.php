<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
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

    /** Tournament: classification range of the players assigned automatically (SPEC §2.3). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $classificationMin = null;

    /** Null: open-ended. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $classificationMax = null;

    /** @var Collection<int, MatchGroup> */
    #[ORM\OneToMany(targetEntity: MatchGroup::class, mappedBy: 'category')]
    #[ORM\OrderBy(['name' => SortDirection::Ascending])]
    public private(set) Collection $groups;

    /** @var Collection<int, CupRound> cup: rounds with a deadline, by number */
    #[ORM\OneToMany(
        targetEntity: CupRound::class,
        mappedBy: 'category',
        cascade: ['persist'],
        orphanRemoval: true,
        indexBy: 'number',
    )]
    public private(set) Collection $cupRounds;

    public function __construct(Competition $competition, string $name, int $sort)
    {
        $this->id = Uuid::v7();
        $this->competition = $competition;
        $this->groups = new ArrayCollection();
        $this->cupRounds = new ArrayCollection();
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

    /**
     * Cup: the last day to play a round (1 = first round), null without a deadline.
     */
    public function roundDeadline(int $round): ?\DateTimeImmutable
    {
        return $this->cupRounds->get($round)?->playBy;
    }

    public function changeRoundDeadline(int $round, ?\DateTimeImmutable $playBy): void
    {
        if (null === $playBy) {
            $this->cupRounds->remove($round);

            return;
        }

        $existing = $this->cupRounds->get($round);

        if (null === $existing) {
            $this->cupRounds->set($round, new CupRound($this, $round, $playBy));

            return;
        }

        $existing->changePlayBy($playBy);
    }

    /**
     * Drops the deadlines of rounds a rebuilt bracket no longer has.
     */
    public function limitRoundDeadlines(int $rounds): void
    {
        foreach ($this->cupRounds->getKeys() as $round) {
            if ($round <= $rounds) {
                continue;
            }

            $this->cupRounds->remove($round);
        }
    }

    /**
     * Tournament: players with a classification in [min, max] (max null: no upper limit) are assigned to
     * this category automatically; no range (both null): only by hand.
     */
    public function changeClassificationRange(?int $min, ?int $max): void
    {
        if (null === $min && null !== $max) {
            throw new \InvalidArgumentException('A classification range needs a minimum.');
        }

        if (null !== $min && null !== $max && $max < $min) {
            throw new \InvalidArgumentException('The classification range ends before it starts.');
        }

        $this->classificationMin = $min;
        $this->classificationMax = $max;
    }

    public function coversClassification(int $value): bool
    {
        return (
            null !== $this->classificationMin
            && $value >= $this->classificationMin
            && (null === $this->classificationMax || $value <= $this->classificationMax)
        );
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
