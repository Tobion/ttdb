<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Team;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Team>
 */
final class TeamFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Team::class;
    }

    #[Override]
    protected function defaults(): array
    {
        $number = self::faker()->unique()->numberBetween(1, 999);

        return [
            'competition' => CompetitionFactory::new(),
            'club' => ClubFactory::new(),
            'number' => $number,
            'slug' => 'team-' . $number,
        ];
    }
}
