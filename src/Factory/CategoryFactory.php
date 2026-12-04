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
        $code = self::faker()->unique()->randomLetter();

        return [
            'competition' => CompetitionFactory::new(),
            'code' => $code,
            'name' => 'Kategorie ' . strtoupper($code),
            'sort' => 1,
        ];
    }
}
