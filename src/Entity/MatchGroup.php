<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Standings\RuleSet;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A group of a league category, e.g. "Gruppe A1" (the name is the displayed label): its teams play a
 * double round robin; the rule set decides match points and ranking (SPEC §2.2).
 */
#[ORM\Entity]
#[Auditable]
final class MatchGroup
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'groups')]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Category $category;

    #[ORM\Column(length: 50)]
    public private(set) string $name;

    #[ORM\Column(length: 20, enumType: RuleSet::class)]
    public private(set) RuleSet $ruleSet;

    /**
     * How many teams at the top move up and at the bottom move down (marked in the standings). The TK decides
     * each season (WR 11.3, 13.2); a withdrawn team is relegated in any case (WR 13.3).
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    public private(set) int $promotionPlaces = 0;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    public private(set) int $relegationPlaces = 0;

    /** Until set, the group's matches are a draft only the TK sees (generated schedule, SPEC §4). */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $schedulePublishedAt = null;

    public function __construct(Category $category, string $name, RuleSet $ruleSet = RuleSet::Firmensport)
    {
        $this->id = Uuid::v7();
        $this->category = $category;
        $this->change($name, $ruleSet);
    }

    public function publishSchedule(\DateTimeImmutable $at): void
    {
        $this->schedulePublishedAt ??= $at;
    }

    public function isSchedulePublished(): bool
    {
        return null !== $this->schedulePublishedAt;
    }

    public function change(string $name, RuleSet $ruleSet): void
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException('A group needs a name.');
        }

        $this->name = $name;
        $this->ruleSet = $ruleSet;
    }

    public function changeZones(int $promotionPlaces, int $relegationPlaces): void
    {
        if ($promotionPlaces < 0 || $relegationPlaces < 0) {
            throw new \InvalidArgumentException('The number of places cannot be negative.');
        }

        $this->promotionPlaces = $promotionPlaces;
        $this->relegationPlaces = $relegationPlaces;
    }

    /**
     * The zone of a rank among the group's teams: promotion, relegation or none. The zones never overlap: with
     * few teams promotion wins.
     */
    public function zoneOf(int $rank, int $teams): ?string
    {
        if ($rank <= $this->promotionPlaces) {
            return 'promotion';
        }

        return $rank > ($teams - $this->relegationPlaces) ? 'relegation' : null;
    }
}
