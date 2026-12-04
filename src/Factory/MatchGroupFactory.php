<?php

declare(strict_types=1);

namespace App\Factory;

use App\Domain\Standings\RuleSet;
use App\Entity\MatchGroup;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<MatchGroup>
 */
final class MatchGroupFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return MatchGroup::class;
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'category' => CategoryFactory::new(),
            'code' => (string) self::faker()->unique()->numberBetween(1, 99),
            'ruleSet' => RuleSet::Firmensport,
        ];
    }
}
