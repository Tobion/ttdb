<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Category;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Category>
 */
final class CategoryFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Category::class;
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'competition' => CompetitionFactory::new(),
            'name' => 'Kategorie ' . strtoupper(self::faker()->randomLetter()),
            'sort' => 1,
        ];
    }
}
