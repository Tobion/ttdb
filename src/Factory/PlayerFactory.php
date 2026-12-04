<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Player;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Player>
 */
final class PlayerFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Player::class;
    }

    public function withLicenceNumber(int $licenceNumber): self
    {
        return $this->afterInstantiate(static fn(Player $player) => $player->assignLicenceNumber($licenceNumber));
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'person' => PersonFactory::new(),
        ];
    }
}
