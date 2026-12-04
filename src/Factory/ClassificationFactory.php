<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Classification;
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

    #[Override]
    protected function defaults(): array
    {
        return [
            'player' => PlayerFactory::new(),
            'season' => SeasonFactory::new(),
            'value' => self::faker()->numberBetween(1, 12),
            'provisional' => false,
            'validFrom' => new \DateTimeImmutable('today'),
            'setAt' => new \DateTimeImmutable(),
        ];
    }
}
