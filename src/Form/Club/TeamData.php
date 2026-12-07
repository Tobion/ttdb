<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Entity\Person;
use App\Entity\Player;
use App\Entity\Team;
use App\Entity\Venue;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Club admin: number, players, venue and captain (league only) of a team – all required. The form shows as
 * many player slots as the competition format has positions (league: 3 regular players, cup: 2).
 */
final class TeamData
{
    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 99)]
    public ?int $number = null;

    public ?Venue $venue = null;

    public ?Person $captain = null;

    public ?Player $player1 = null;

    public ?Player $player2 = null;

    public ?Player $player3 = null;

    public static function fromEntity(Team $team): self
    {
        $data = new self();
        $data->number = $team->number;
        $data->venue = $team->venue;
        $data->captain = $team->captain;
        [$data->player1, $data->player2, $data->player3] = [...$team->players(), null, null, null];

        return $data;
    }

    /**
     * @return list<Player>
     */
    public function players(): array
    {
        return array_values(array_filter([$this->player1, $this->player2, $this->player3]));
    }

    #[Assert\Callback]
    public function validateDistinctPlayers(ExecutionContextInterface $context): void
    {
        $ids = array_map(static fn(Player $player): string => $player->id->toRfc4122(), $this->players());

        if (count($ids) !== count(array_unique($ids))) {
            $context->buildViolation('team.player_listed_twice')->atPath('player2')->addViolation();
        }
    }
}
