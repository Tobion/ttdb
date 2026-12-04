<?php

declare(strict_types=1);

namespace App\Factory;

use App\Entity\Person;
use Override;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * @extends PersistentObjectFactory<Person>
 */
final class PersonFactory extends PersistentObjectFactory
{
    #[Override]
    public static function class(): string
    {
        return Person::class;
    }

    #[Override]
    protected function defaults(): array
    {
        return [
            'firstName' => self::faker()->firstName(),
            'lastName' => self::faker()->lastName(),
        ];
    }

    #[Override]
    protected function initialize(): static
    {
        return $this->afterInstantiate(static function (Person $person): void {
            $person->changeContact(
                email: self::faker()->unique()->safeEmail(),
                phoneMobile: self::faker()->numerify('079 ### ## ##'),
            );
        });
    }
}
