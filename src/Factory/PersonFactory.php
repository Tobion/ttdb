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

    /** A given e-mail address instead of a random one (null: none). */
    public function withEmail(?string $email): self
    {
        return $this->afterInstantiate(static function (Person $person) use ($email): void {
            $person->changeContact($email, $person->phoneMobile, $person->phoneBusiness, $person->phonePrivate);
        });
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
