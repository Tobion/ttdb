<?php

declare(strict_types=1);

namespace App\Factory;

use App\Domain\Competition\CompetitionType;
use App\Entity\Competition;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Competition>
 */
final class CompetitionFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Competition::class;
    }

    public function cup(): self
    {
        return $this->with(['type' => CompetitionType::Cup, 'name' => 'Mannschaftscup', 'shortName' => 'Cup']);
    }

    public function tournament(): self
    {
        return $this->with([
            'type' => CompetitionType::Tournament,
            'name' => 'Ranglistenturnier',
            'shortName' => 'RLT',
        ]);
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'season' => SeasonFactory::new(),
            'type' => CompetitionType::League,
            'name' => 'Mannschaftsmeisterschaft',
            'shortName' => 'Meisterschaft',
        ];
    }
}
