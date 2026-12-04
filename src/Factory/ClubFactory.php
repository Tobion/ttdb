<?php

declare(strict_types=1);

namespace App\Factory;

use App\Domain\Slug\SlugGenerator;
use App\Entity\Club;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Club>
 */
final class ClubFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Club::class;
    }

    #[Override]
    protected function defaults(): array
    {
        $shortName =
            self::faker()->unique()->lastName() . ' ' . ['AG', 'Bank', 'Group'][self::faker()->numberBetween(0, 2)];

        return [
            'number' => self::faker()->unique()->numberBetween(1, 999),
            'name' => 'TTC ' . $shortName,
            'shortName' => $shortName,
            'slug' => new SlugGenerator()->slugify($shortName),
        ];
    }
}
