<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Region;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Region>
 */
final class RegionFactory extends PersistentObjectFactory
{
    /**
     * The region of the dev and test data unless another one is given: Zürich, created once.
     */
    public static function zurich(): Region
    {
        return self::findOrCreate([
            'slug' => 'zh',
            'name' => 'SFFS Tischtennis Region Zürich',
            'shortName' => 'Zürich',
        ]);
    }

    #[Override]
    public static function class(): string
    {
        return Region::class;
    }

    #[Override]
    protected function defaults(): array
    {
        $city = self::faker()->unique()->city();

        return [
            'name' => 'Region ' . $city,
            'shortName' => $city,
            'slug' => self::faker()->unique()->lexify('??????'),
        ];
    }
}
