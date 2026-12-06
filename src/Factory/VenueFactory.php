<?php

declare(strict_types=1);

namespace App\Factory;

use App\Domain\Slug\SlugGenerator;
use App\Domain\Venue\Weekday;
use App\Entity\Embeddable\Address;
use App\Entity\Venue;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Venue>
 */
final class VenueFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Venue::class;
    }

    /**
     * Hall opens 30 minutes before the start and closes at the given time (empty: only the opening time).
     */
    public function withHallTimes(?string $closesAt = '22:00'): self
    {
        return $this->afterInstantiate(static function (Venue $venue) use ($closesAt): void {
            $venue->changeSchedule(
                $venue->weekday,
                $venue->defaultStartTime,
                $venue->defaultStartTime->modify('-30 minutes'),
                null === $closesAt ? null : new \DateTimeImmutable($closesAt),
            );
        });
    }

    #[Override]
    protected function defaults(): array
    {
        $name = 'Turnhalle ' . self::faker()->unique()->lastName();

        return [
            'club' => ClubFactory::new(),
            'name' => $name,
            'slug' => new SlugGenerator()->slugify($name),
            'weekday' => Weekday::cases()[self::faker()->numberBetween(0, 3)],
            'defaultStartTime' => new \DateTimeImmutable(
                ['19:30', '19:45', '20:00'][self::faker()->numberBetween(0, 2)],
            ),
        ];
    }

    #[Override]
    protected function initialize(): static
    {
        return $this->afterInstantiate(static function (Venue $venue): void {
            $venue->changeAddress(
                new Address(self::faker()->streetAddress(), self::faker()->numerify('80##'), 'Zürich'),
                phone: null,
            );
        });
    }
}
