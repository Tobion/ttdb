<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Category;
use App\Entity\MatchGroup;
use App\Entity\Person;
use App\Entity\Team;
use App\Entity\Venue;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * TK: category and group (league) or category and seed (cup) of a team, its venue and captain (league) and
 * its withdrawal.
 */
final class TeamAssignmentData
{
    public ?Category $category = null;

    public ?MatchGroup $group = null;

    #[Assert\Positive]
    public ?int $seed = null;

    public ?Venue $venue = null;

    public ?Person $captain = null;

    public ?\DateTimeImmutable $withdrawnAt = null;

    public static function fromEntity(Team $team): self
    {
        $data = new self();
        $data->category = $team->category;
        $data->group = $team->group;
        $data->seed = $team->seed;
        $data->venue = $team->venue;
        $data->captain = $team->captain;
        $data->withdrawnAt = $team->withdrawnAt;

        return $data;
    }

    #[Assert\Callback]
    public function validateGroup(ExecutionContextInterface $context): void
    {
        if (
            null !== $this->group
            && (null === $this->category || !$this->group->category->id->equals($this->category->id))
        ) {
            $context->buildViolation('team.group_not_in_category')->atPath('group')->addViolation();
        }
    }

    public function applyTo(Team $team): void
    {
        $team->assignTo($this->category, $this->group);
        $team->changeSeed($this->seed);
        $team->changeContact($this->captain, $this->venue);
        $team->withdraw($this->withdrawnAt);
    }
}
