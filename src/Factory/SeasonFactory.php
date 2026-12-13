<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Season;
use Override;
use Zenstruck\Foundry\LazyValue;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Season>
 */
final class SeasonFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Season::class;
    }

    public function forYear(int $startYear): self
    {
        return $this->with(self::attributesForYear($startYear));
    }

    public function current(): self
    {
        return $this->afterInstantiate(static fn(Season $season) => $season->markCurrent(true));
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'region' => LazyValue::new(RegionFactory::zurich(...)),
            ...self::attributesForYear(self::faker()->unique()->numberBetween(2030, 2990)),
        ];
    }

    /**
     * @return array{startYear: int, startsOn: \DateTimeImmutable, endsOn: \DateTimeImmutable}
     */
    private static function attributesForYear(int $startYear): array
    {
        return [
            'startYear' => $startYear,
            'startsOn' => new \DateTimeImmutable(sprintf('%d-08-01', $startYear)),
            'endsOn' => new \DateTimeImmutable(sprintf('%d-05-31', $startYear + 1)),
        ];
    }
}
