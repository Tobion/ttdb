<?php

declare(strict_types=1);

namespace App\Domain\Venue;

/**
 * Weekday a venue is available for home matches. Backed by ISO-8601 names, ordered Monday first.
 */
enum Weekday: string
{
    case Monday = 'monday';
    case Tuesday = 'tuesday';
    case Wednesday = 'wednesday';
    case Thursday = 'thursday';
    case Friday = 'friday';
    case Saturday = 'saturday';
    case Sunday = 'sunday';

    /**
     * ISO-8601 day number (1 = Monday … 7 = Sunday), as returned by `DateTimeInterface::format('N')`.
     */
    public function isoNumber(): int
    {
        return match ($this) {
            self::Monday => 1,
            self::Tuesday => 2,
            self::Wednesday => 3,
            self::Thursday => 4,
            self::Friday => 5,
            self::Saturday => 6,
            self::Sunday => 7,
        };
    }

    public static function fromDate(\DateTimeInterface $date): self
    {
        return self::cases()[(int) $date->format('N') - 1];
    }
}
