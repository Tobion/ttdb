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
    #[Assert\Length(max: 50)]
    public ?string $name = null;

    #[Assert\NotNull]
    public ?RuleSet $ruleSet = RuleSet::Firmensport;

    #[Assert\NotNull]
    #[Assert\Range(min: 0, max: 20)]
    public ?int $promotionPlaces = 0;

    #[Assert\NotNull]
    #[Assert\Range(min: 0, max: 20)]
    public ?int $relegationPlaces = 0;

    public static function fromEntity(MatchGroup $group): self
    {
        $data = new self();
        $data->category = $group->category;
        $data->name = $group->name;
        $data->ruleSet = $group->ruleSet;
        $data->promotionPlaces = $group->promotionPlaces;
        $data->relegationPlaces = $group->relegationPlaces;

        return $data;
    }

    public function createEntity(): MatchGroup
    {
        $group = new MatchGroup(
            $this->category ?? throw new \LogicException('Validated form data is incomplete.'),
            (string) $this->name,
            $this->ruleSet ?? RuleSet::Firmensport,
        );
        $group->changeZones((int) $this->promotionPlaces, (int) $this->relegationPlaces);

        return $group;
    }

    public function applyTo(MatchGroup $group): void
    {
        $group->change((string) $this->name, $this->ruleSet ?? RuleSet::Firmensport);
        $group->changeZones((int) $this->promotionPlaces, (int) $this->relegationPlaces);
    }
}
