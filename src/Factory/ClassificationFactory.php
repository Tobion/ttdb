<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Classification;
use App\Entity\Season;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Classification>
 */
final class ClassificationFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Classification::class;
    }

    /**
     * "season": shorthand for a classification valid from the season's first day (default: today) –
     * classifications themselves are global (SPEC §2.9).
     */
    #[Override]
    protected function initialize(): static
    {
        return $this->beforeInstantiate(static function (array $attributes): array {
            $season = match (true) {
                ($attributes['season'] ?? null) instanceof Season => $attributes['season'],
                ($attributes['season'] ?? null) instanceof SeasonFactory => $attributes['season']->create(),
                default => null,
            };
            unset($attributes['season']);
            $attributes['validFrom'] ??= $season->startsOn ?? new \DateTimeImmutable('today');

            return $attributes;
        });
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'player' => PlayerFactory::new(),
            'value' => self::faker()->numberBetween(1, 12),
            'provisional' => false,
            'setAt' => new \DateTimeImmutable(),
        ];
    }
}
