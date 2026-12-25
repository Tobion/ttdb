<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\MatchDate\ProposedDate;
use App\Entity\Venue;

/**
 * A row of the proposal form: ignored without a date (time and venue are prefilled).
 */
final class ProposedDateData
{
    public ?\DateTimeImmutable $date = null;

    public ?\DateTimeImmutable $time = null;

    public ?Venue $venue = null;

    public static function empty(?Venue $venue): self
    {
        $data = new self();
        $data->time = $venue?->defaultStartTime;
        $data->venue = $venue;

        return $data;
    }

    public static function of(\DateTimeImmutable $startsAt, ?Venue $venue): self
    {
        $data = new self();
        $data->date = $startsAt;
        $data->time = $startsAt;
        $data->venue = $venue;

        return $data;
    }

    /**
     * Null without date or time.
     */
    public function toProposedDate(): ?ProposedDate
    {
        if (null === $this->date || null === $this->time) {
            return null;
        }

        return new ProposedDate(
            new \DateTimeImmutable($this->date->format('Y-m-d') . ' ' . $this->time->format('H:i')),
            $this->venue,
        );
    }
}
