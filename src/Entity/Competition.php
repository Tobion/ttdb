<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Competition\CompetitionType;
use App\Domain\Match\MatchFormat;
use App\Repository\CompetitionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A competition of a season: the team championship (league) or the team cup.
 */
#[ORM\Entity(repositoryClass: CompetitionRepository::class)]
#[Auditable]
final class Competition
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Season $season;

    #[ORM\Column(length: 10, enumType: CompetitionType::class)]
    public private(set) CompetitionType $type;

    #[ORM\Column(length: 100)]
    public private(set) string $name;

    #[ORM\Column(length: 20, enumType: MatchFormat::class)]
    public private(set) MatchFormat $format;

    /** League: period of the first half (Vorrunde) for the schedule generator. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $firstHalfFrom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $firstHalfTo = null;

    /** League: period of the second half (Rückrunde). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $secondHalfFrom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $secondHalfTo = null;

    /** Free-text notes, e.g. the cup's round deadlines and final evening (shown on the cup page). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $notes = null;

    /** @var Collection<int, Category> */
    #[ORM\OneToMany(targetEntity: Category::class, mappedBy: 'competition')]
    #[ORM\OrderBy(['sort' => 'ASC', 'name' => 'ASC'])]
    public private(set) Collection $categories;

    public function __construct(Season $season, CompetitionType $type, string $name)
    {
        $this->id = Uuid::v7();
        $this->season = $season;
        $this->type = $type;
        $this->format = $type->defaultFormat();
        $this->categories = new ArrayCollection();
        $this->rename($name);
    }

    public function changeNotes(?string $notes): void
    {
        $notes = trim((string) $notes);
        $this->notes = '' === $notes ? null : $notes;
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException('A competition needs a name.');
        }

        $this->name = $name;
    }

    public function changeHalves(
        ?\DateTimeImmutable $firstHalfFrom,
        ?\DateTimeImmutable $firstHalfTo,
        ?\DateTimeImmutable $secondHalfFrom,
        ?\DateTimeImmutable $secondHalfTo,
    ): void {
        foreach ([
            [$firstHalfFrom,  $firstHalfTo],
            [$secondHalfFrom, $secondHalfTo],
            [$firstHalfTo,    $secondHalfFrom],
        ] as [$from, $to]) {
            if (null !== $from && null !== $to && $to < $from) {
                throw new \InvalidArgumentException('The halves of a competition must be consecutive periods.');
            }
        }

        $this->firstHalfFrom = $firstHalfFrom;
        $this->firstHalfTo = $firstHalfTo;
        $this->secondHalfFrom = $secondHalfFrom;
        $this->secondHalfTo = $secondHalfTo;
    }
}
