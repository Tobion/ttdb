<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\SeasonRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A season, e.g. "2027/28" (slug "2027-28"), running roughly from August to May.
 * Exactly one season is the current one (enforced by a partial unique index).
 */
#[ORM\Entity(repositoryClass: SeasonRepository::class)]
#[ORM\UniqueConstraint(name: 'season_region_name', columns: ['region_id', 'name'])]
#[ORM\UniqueConstraint(name: 'season_single_current', columns: ['region_id'], options: ['where' => 'is_current'])]
#[Auditable]
final class Season
{
    public const int DEFAULT_SUBSTITUTE_LIMIT = 3;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Region $region;

    /** "2027/28" – unique per region. */
    #[ORM\Column(length: 7)]
    public private(set) string $name;

    /** "zh-2027-28": the region's slug and the years (SPEC §2.9). */
    #[ORM\Column(length: 30, unique: true)]
    public private(set) string $slug;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $startsOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public private(set) \DateTimeImmutable $endsOn;

    /** Deadline for the clubs' player registration (Meldeliste, WR 27.1). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $registrationDeadline = null;

    /** Last day for late registrations (WR 27.3: 31 January). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $lateRegistrationDeadline = null;

    /** How often a player may substitute in a team (WR 12.5, amended by OV 2025). Informational only in v1. */
    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $substituteLimit = self::DEFAULT_SUBSTITUTE_LIMIT;

    #[ORM\Column(name: 'is_current')]
    public private(set) bool $current = false;

    /**
     * When the TK closed the season's Elo ratings (SPEC §2.5, §2.9): classified the next season and/or froze the
     * ratings up to its end. Each season is closed once, the seasons of a region oldest first.
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $ratingsClosedAt = null;

    /** @var Collection<int, BlockedDate> */
    #[ORM\OneToMany(targetEntity: BlockedDate::class, mappedBy: 'season', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['dateFrom' => SortDirection::Ascending])]
    public private(set) Collection $blockedDates;

    public function __construct(
        Region $region,
        int $startYear,
        \DateTimeImmutable $startsOn,
        \DateTimeImmutable $endsOn,
    ) {
        if ($startYear < 2000 || $startYear > 2998) {
            throw new \InvalidArgumentException(sprintf('Invalid season start year %d.', $startYear));
        }

        $this->id = Uuid::v7();
        $this->region = $region;
        $this->name = self::nameOf($startYear);
        $this->slug = self::slugOf($region, $startYear);
        $this->blockedDates = new ArrayCollection();
        $this->changeDates($startsOn, $endsOn);
    }

    /** 2027 for the season "2027/28". */
    public int $startYear {
        get => (int) substr($this->name, offset: 0, length: 4);
    }

    /** "ZH 2027/28": the name with the region's slug, where seasons of several regions are listed together. */
    public string $label {
        get => strtoupper($this->region->slug) . ' ' . $this->name;
    }

    /**
     * "2027/28" for the start year 2027.
     */
    public static function nameOf(int $startYear): string
    {
        return sprintf('%d/%02d', $startYear, ($startYear + 1) % 100);
    }

    /**
     * "zh-2027-28" for the start year 2027 in the region "zh".
     */
    public static function slugOf(Region $region, int $startYear): string
    {
        return sprintf('%s-%d-%02d', $region->slug, $startYear, ($startYear + 1) % 100);
    }

    /**
     * Clubs may register players until the late registration deadline (WR 27.3) and never after the
     * season ended. Afterwards only the TK registers players.
     */
    public function isRegistrationOpen(\DateTimeImmutable $now): bool
    {
        $today = $now->setTime(hour: 0, minute: 0);

        return (
            $today <= $this->endsOn
            && (null === $this->lateRegistrationDeadline || $today <= $this->lateRegistrationDeadline)
        );
    }

    /**
     * Clubs register and change teams until the regular registration deadline (Meldeschluss); late
     * registrations (Nachmeldungen) are for players only. Never after the season ended.
     */
    public function isTeamRegistrationOpen(\DateTimeImmutable $now): bool
    {
        $today = $now->setTime(hour: 0, minute: 0);

        return (
            $today <= $this->endsOn
            && (null === $this->registrationDeadline || $today <= $this->registrationDeadline)
        );
    }

    /**
     * The given day if it lies within the season, otherwise the season's first or last day.
     */
    public function clampDate(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $day = $date->setTime(hour: 0, minute: 0);

        return max($this->startsOn, min($this->endsOn, $day));
    }

    public function changeDates(\DateTimeImmutable $startsOn, \DateTimeImmutable $endsOn): void
    {
        if ($endsOn <= $startsOn) {
            throw new \InvalidArgumentException('A season must end after it starts.');
        }

        $this->startsOn = $startsOn;
        $this->endsOn = $endsOn;
    }

    public function changeRegistrationDeadlines(
        ?\DateTimeImmutable $registrationDeadline,
        ?\DateTimeImmutable $lateRegistrationDeadline,
    ): void {
        if (
            null !== $registrationDeadline
            && null !== $lateRegistrationDeadline
            && $lateRegistrationDeadline < $registrationDeadline
        ) {
            throw new \InvalidArgumentException('The late registration deadline cannot be before the regular one.');
        }

        $this->registrationDeadline = $registrationDeadline;
        $this->lateRegistrationDeadline = $lateRegistrationDeadline;
    }

    public function changeSubstituteLimit(int $substituteLimit): void
    {
        if ($substituteLimit < 0) {
            throw new \InvalidArgumentException('The substitute limit cannot be negative.');
        }

        $this->substituteLimit = $substituteLimit;
    }

    public function addBlockedDate(
        \DateTimeImmutable $dateFrom,
        \DateTimeImmutable $dateTo,
        string $reason,
    ): BlockedDate {
        $blockedDate = new BlockedDate($this, $dateFrom, $dateTo, $reason);
        $this->blockedDates->add($blockedDate);

        return $blockedDate;
    }

    public function removeBlockedDate(BlockedDate $blockedDate): void
    {
        $this->blockedDates->removeElement($blockedDate);
    }

    /**
     * Use {@see \App\Domain\Rating\SeasonRatingClosing::close()} to close a season's ratings.
     *
     * @internal
     */
    public function closeRatings(\DateTimeImmutable $at): void
    {
        $this->ratingsClosedAt ??= $at;
    }

    public function areRatingsClosed(): bool
    {
        return null !== $this->ratingsClosedAt;
    }

    /**
     * Use {@see \App\Domain\Season\CurrentSeason::switchTo()} to switch the current season.
     *
     * @internal
     */
    public function markCurrent(bool $current): void
    {
        $this->current = $current;
    }
}
