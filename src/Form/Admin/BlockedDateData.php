<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\BlockedDate;
use App\Entity\Season;
use Symfony\Component\Validator\Constraints as Assert;

final class BlockedDateData
{
    #[Assert\NotNull]
    public ?Season $season = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $dateFrom = null;

    #[Assert\NotNull]
    #[Assert\GreaterThanOrEqual(propertyPath: 'dateFrom', message: 'blocked_date.ends_after_start')]
    public ?\DateTimeImmutable $dateTo = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $reason = null;

    public static function fromEntity(BlockedDate $blockedDate): self
    {
        $data = new self();
        $data->season = $blockedDate->season;
        $data->dateFrom = $blockedDate->dateFrom;
        $data->dateTo = $blockedDate->dateTo;
        $data->reason = $blockedDate->reason;

        return $data;
    }

    public function createEntity(): BlockedDate
    {
        $season = $this->season ?? throw new \LogicException('Validated form data is incomplete.');

        return $season->addBlockedDate($this->from(), $this->to(), (string) $this->reason);
    }

    public function applyTo(BlockedDate $blockedDate): void
    {
        $blockedDate->change($this->from(), $this->to(), (string) $this->reason);
    }

    private function from(): \DateTimeImmutable
    {
        return $this->dateFrom ?? throw new \LogicException('Validated form data is incomplete.');
    }

    private function to(): \DateTimeImmutable
    {
        return $this->dateTo ?? throw new \LogicException('Validated form data is incomplete.');
    }
}
