<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\AppUser;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<AppUser>
 */
final class AppUserFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return AppUser::class;
    }

    public function tk(): self
    {
        return $this->afterInstantiate(static fn(AppUser $user) => $user->grantTk());
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'person' => PersonFactory::new(),
            'email' => self::faker()->unique()->safeEmail(),
        ];
    }
}
