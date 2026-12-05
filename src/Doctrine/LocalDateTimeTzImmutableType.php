<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeTzImmutableType;
use Override;

/**
 * Replaces Doctrine's `datetimetz_immutable`: values loaded from PostgreSQL carry the offset of the
 * database session (UTC), so they are converted to the PHP default timezone (Europe/Zurich).
 *
 * Without this, a Symfony form shows 20:00 (Zurich) as 18:00: its transformer only converts between
 * timezones with different names, and saving the form then moves the date by the offset.
 */
final class LocalDateTimeTzImmutableType extends DateTimeTzImmutableType
{
    #[Override]
    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?\DateTimeImmutable
    {
        return parent::convertToPHPValue($value, $platform)
            ?->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }
}
