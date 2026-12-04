<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use Doctrine\ORM\Mapping as ORM;

/**
 * Postal address (all parts optional). Immutable value object embedded in Person and Venue.
 */
#[ORM\Embeddable]
final readonly class Address
{
    #[ORM\Column(length: 100, nullable: true)]
    public ?string $street;

    #[ORM\Column(length: 10, nullable: true)]
    public ?string $zip;

    #[ORM\Column(length: 60, nullable: true)]
    public ?string $city;

    public function __construct(?string $street = null, ?string $zip = null, ?string $city = null)
    {
        $this->street = self::emptyToNull($street);
        $this->zip = self::emptyToNull($zip);
        $this->city = self::emptyToNull($city);
    }

    public function isEmpty(): bool
    {
        return null === $this->street && null === $this->zip && null === $this->city;
    }

    private static function emptyToNull(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
