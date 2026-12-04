<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Standings\RuleSet;
use App\Entity\Category;
use App\Entity\MatchGroup;
use Symfony\Component\Validator\Constraints as Assert;

final class MatchGroupData
{
    #[Assert\NotNull]
    public ?Category $category = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 10)]
    public ?string $code = null;

    #[Assert\NotNull]
    public ?RuleSet $ruleSet = RuleSet::Firmensport;

    public static function fromEntity(MatchGroup $group): self
    {
        $data = new self();
        $data->category = $group->category;
        $data->code = $group->code;
        $data->ruleSet = $group->ruleSet;

        return $data;
    }

    public function createEntity(): MatchGroup
    {
        return new MatchGroup(
            $this->category ?? throw new \LogicException('Validated form data is incomplete.'),
            (string) $this->code,
            $this->ruleSet ?? RuleSet::Firmensport,
        );
    }

    public function applyTo(MatchGroup $group): void
    {
        $group->change((string) $this->code, $this->ruleSet ?? RuleSet::Firmensport);
    }
}
