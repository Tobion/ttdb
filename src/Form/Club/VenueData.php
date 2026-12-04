<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Domain\Venue\Weekday;
use App\Entity\Venue;
use App\Form\AddressData;
use Symfony\Component\Validator\Constraints as Assert;

final class VenueData
{
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    #[Assert\Valid]
    public AddressData $address;

    #[Assert\Length(max: 30)]
    public ?string $phone = null;

    #[Assert\NotNull]
    public ?Weekday $weekday = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $defaultStartTime = null;

    public ?\DateTimeImmutable $opensAt = null;

    #[Assert\GreaterThan(propertyPath: 'opensAt', message: 'venue.closes_after_opening')]
    public ?\DateTimeImmutable $closesAt = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 20)]
    public ?int $maxParallelMatches = 1;

    public bool $active = true;

    public function __construct()
    {
        $this->address = new AddressData();
        $this->defaultStartTime = new \DateTimeImmutable('20:00');
    }

    public static function fromEntity(Venue $venue): self
    {
        $data = new self();
        $data->name = $venue->name;
        $data->address = AddressData::fromAddress($venue->address);
        $data->phone = $venue->phone;
        $data->weekday = $venue->weekday;
        $data->defaultStartTime = $venue->defaultStartTime;
        $data->opensAt = $venue->opensAt;
        $data->closesAt = $venue->closesAt;
        $data->maxParallelMatches = $venue->maxParallelMatches;
        $data->active = $venue->active;

        return $data;
    }

    public function applyTo(Venue $venue): void
    {
        $venue->rename((string) $this->name);
        $venue->changeAddress($this->address->toAddress(), $this->phone);
        $venue->changeSchedule($this->weekdayValue(), $this->startTime(), $this->opensAt, $this->closesAt);
        $venue->changeMaxParallelMatches((int) $this->maxParallelMatches);
        $venue->activate($this->active);
    }

    public function weekdayValue(): Weekday
    {
        return $this->weekday ?? throw new \LogicException('Validated form data is incomplete.');
    }

    public function startTime(): \DateTimeImmutable
    {
        return $this->defaultStartTime ?? throw new \LogicException('Validated form data is incomplete.');
    }
}
