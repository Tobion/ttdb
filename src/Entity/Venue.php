<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Venue\Weekday;
use App\Entity\Embeddable\Address;
use App\Repository\VenueRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A club's playing venue (Spiellokal) with the weekday and default start time of home matches.
 * Shown inline on the club page (anchor "#venue-{slug}"), so the slug is unique per club.
 */
#[ORM\Entity(repositoryClass: VenueRepository::class)]
#[ORM\UniqueConstraint(name: 'venue_club_slug', columns: ['club_id', 'slug'])]
#[Auditable]
final class Venue
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'venues')]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Club $club;

    #[ORM\Column(length: 100)]
    public private(set) string $name;

    #[ORM\Column(length: 110)]
    public private(set) string $slug;

    #[ORM\Embedded(class: Address::class)]
    public private(set) Address $address;

    #[ORM\Column(length: 30, nullable: true)]
    public private(set) ?string $phone = null;

    #[ORM\Column(length: 10, enumType: Weekday::class)]
    public private(set) Weekday $weekday;

    #[ORM\Column(type: Types::TIME_IMMUTABLE)]
    public private(set) \DateTimeImmutable $defaultStartTime;

    #[ORM\Column(type: Types::TIME_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $opensAt = null;

    #[ORM\Column(type: Types::TIME_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $closesAt = null;

    /** How many matches can be played here on the same evening (respected by the schedule generator). */
    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $maxParallelMatches = 1;

    #[ORM\Column]
    public private(set) bool $active = true;

    public function __construct(
        Club $club,
        string $name,
        string $slug,
        Weekday $weekday,
        \DateTimeImmutable $defaultStartTime,
    ) {
        $this->id = Uuid::v7();
        $this->club = $club;
        $this->slug = $slug;
        $this->address = new Address();
        $this->rename($name);
        $this->changeSchedule($weekday, $defaultStartTime, null, null);
    }

    public function rename(string $name): void
    {
        $name = trim($name);

        if ('' === $name) {
            throw new \InvalidArgumentException('The venue name must not be empty.');
        }

        $this->name = $name;
    }

    public function changeAddress(Address $address, ?string $phone): void
    {
        $this->address = $address;
        $phone = null === $phone ? null : trim($phone);
        $this->phone = '' === $phone ? null : $phone;
    }

    public function changeSchedule(
        Weekday $weekday,
        \DateTimeImmutable $defaultStartTime,
        ?\DateTimeImmutable $opensAt,
        ?\DateTimeImmutable $closesAt,
    ): void {
        if (null !== $opensAt && null !== $closesAt && $closesAt <= $opensAt) {
            throw new \InvalidArgumentException('The hall must close after it opens.');
        }

        $this->weekday = $weekday;
        $this->defaultStartTime = $defaultStartTime;
        $this->opensAt = $opensAt;
        $this->closesAt = $closesAt;
    }

    public function changeMaxParallelMatches(int $maxParallelMatches): void
    {
        if ($maxParallelMatches < 1) {
            throw new \InvalidArgumentException('A venue must allow at least one match per evening.');
        }

        $this->maxParallelMatches = $maxParallelMatches;
    }

    public function activate(bool $active = true): void
    {
        $this->active = $active;
    }
}
