<?php

declare(strict_types=1);

namespace App\Validator;

use App\Entity\AppUser;
use App\Entity\Person;
use Override;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Compound;
use Symfony\Component\Validator\Constraints\Sequentially;

/**
 * Class constraint for form DTOs with a person's (contact) `email`: it must not belong to another person, neither as
 * contact nor as login e-mail – whoever logs in with it would be that person (SPEC §3). A person being edited is
 * recognized by the DTO's `id`.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class UniquePersonEmail extends Compound
{
    public function __construct(
        public string $message = 'person.email_unique',
    ) {
        parent::__construct();
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return list<Constraint>
     */
    #[Override]
    protected function getConstraints(array $options): array
    {
        return [new Sequentially([
            new UniqueField(
                entityClass: Person::class,
                entityField: 'email',
                property: 'email',
                message: $this->message,
                lowercase: true,
            ),
            new UniqueField(
                entityClass: AppUser::class,
                entityField: 'email',
                property: 'email',
                message: $this->message,
                lowercase: true,
                entityIdProperty: 'person.id',
            ),
        ])];
    }

    #[Override]
    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
