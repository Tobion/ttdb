<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\PlayerRegistration;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<PlayerRegistration>
 */
final class PlayerRegistrationFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return PlayerRegistration::class;
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'player' => PlayerFactory::new(),
            'season' => SeasonFactory::new(),
            'club' => ClubFactory::new(),
            'registeredAt' => \DateTimeImmutable::createFromMutable(self::faker()->dateTimeBetween('-1 year')),
        ];
    }
}
