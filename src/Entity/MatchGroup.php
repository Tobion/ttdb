<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Standings\RuleSet;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A group of a league category (e.g. "A1"): its teams play a double round robin; the rule set decides
 * match points and ranking (SPEC §2.2).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'match_group_category_code', columns: ['category_id', 'code'])]
#[Auditable]
final class MatchGroup
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'groups')]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Category $category;

    #[ORM\Column(length: 10)]
    public private(set) string $code;

    #[ORM\Column(length: 20, enumType: RuleSet::class)]
    public private(set) RuleSet $ruleSet;

    public function __construct(Category $category, string $code, RuleSet $ruleSet = RuleSet::Firmensport)
    {
        $this->id = Uuid::v7();
        $this->category = $category;
        $this->change($code, $ruleSet);
    }

    public function change(string $code, RuleSet $ruleSet): void
    {
        $code = strtoupper(trim($code));

        if ('' === $code) {
            throw new \InvalidArgumentException('A group needs a code.');
        }

        $this->code = $code;
        $this->ruleSet = $ruleSet;
    }
}
