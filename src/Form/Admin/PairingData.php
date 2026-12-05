<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\MatchGroup;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A league pairing: group, home and away team, date/time and venue (default: the home team's venue).
 */
final class PairingData
{
    #[Assert\NotNull]
    public ?MatchGroup $group = null;

    #[Assert\NotNull]
    public ?Team $homeTeam = null;

    #[Assert\NotNull]
    public ?Team $awayTeam = null;

    public ?\DateTimeImmutable $scheduledAt = null;

    public ?Venue $venue = null;

    public static function fromEntity(TeamMatch $match): self
    {
        $data = new self();
        $data->group = $match->group;
        $data->homeTeam = $match->homeTeam;
        $data->awayTeam = $match->awayTeam;
        $data->scheduledAt = $match->scheduledAt;
        $data->venue = $match->venue;

        return $data;
    }

    #[Assert\Callback]
    public function validateTeams(ExecutionContextInterface $context): void
    {
        if (null !== $this->homeTeam && null !== $this->awayTeam && $this->homeTeam->id->equals($this->awayTeam->id)) {
            $context->buildViolation('pairing.same_team')->atPath('awayTeam')->addViolation();
        }

        foreach (['homeTeam' => $this->homeTeam, 'awayTeam' => $this->awayTeam] as $path => $team) {
            if (null === $team || null === $this->group) {
                continue;
            }

            if (null === $team->group || !$team->group->id->equals($this->group->id)) {
                $context
                    ->buildViolation('pairing.team_not_in_group')
                    ->setParameter('%team%', $team->name)
                    ->atPath($path)
                    ->addViolation();
            }
        }
    }
}
