<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Standings\RuleSet;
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

    public function __construct(Category $category, string $name, RuleSet $ruleSet = RuleSet::Firmensport)
    {
        $this->id = Uuid::v7();
        $this->category = $category;
        $this->change($name, $ruleSet);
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
}
