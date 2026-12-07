<?php

declare(strict_types=1);

namespace App\Factory;

use App\Domain\Standings\RuleSet;
use App\Entity\MatchGroup;
use Override;
use Zenstruck\Foundry\Object\Instantiator;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Groups with a published schedule (their matches are public) unless {@see draft()}.
 *
 * @extends PersistentObjectFactory<MatchGroup>
 */
final class MatchGroupFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return MatchGroup::class;
    }

    /**
     * Schedule not published yet: its matches are a draft only the TK sees.
     */
    public function draft(): self
    {
        return $this->with(['published' => false]);
    }

    #[Override]
    protected function initialize(): static
    {
        return $this->instantiateWith(Instantiator::withConstructor()->allowExtra(
            'published',
        ))->afterInstantiate(static function (MatchGroup $group, array $attributes): void {
            if (false !== ($attributes['published'] ?? true)) {
                $group->publishSchedule(new \DateTimeImmutable('2027-07-01'));
            }
        });
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'category' => CategoryFactory::new(),
            'name' => 'Gruppe ' . self::faker()->numberBetween(1, 9),
            'ruleSet' => RuleSet::Firmensport,
        ];
    }
}
