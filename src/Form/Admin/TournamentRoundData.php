<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Competition;
use App\Entity\TournamentRound;
use Symfony\Component\Validator\Constraints as Assert;

final class TournamentRoundData
{
    #[Assert\NotNull]
    public ?Competition $competition = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 20)]
    public ?int $number = 1;

    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    public ?string $name = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $weekFrom = null;

    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(propertyPath: 'weekFrom', message: 'competition.period_order')]
    public ?\DateTimeImmutable $weekTo = null;

    public static function fromEntity(TournamentRound $round): self
    {
        $data = new self();
        $data->competition = $round->competition;
        $data->number = $round->number;
        $data->name = $round->name;
        $data->weekFrom = $round->weekFrom;
        $data->weekTo = $round->weekTo;

        return $data;
    }

    public function createEntity(): TournamentRound
    {
        return new TournamentRound(
            $this->competition ?? throw new \LogicException('Validated form data is incomplete.'),
            (int) $this->number,
            (string) $this->name,
            $this->weekFrom ?? throw new \LogicException('Validated form data is incomplete.'),
            $this->weekTo ?? throw new \LogicException('Validated form data is incomplete.'),
        );
    }

    public function applyTo(TournamentRound $round): void
    {
        $round->change(
            (string) $this->name,
            $this->weekFrom ?? throw new \LogicException('Validated form data is incomplete.'),
            $this->weekTo ?? throw new \LogicException('Validated form data is incomplete.'),
        );
    }
}
