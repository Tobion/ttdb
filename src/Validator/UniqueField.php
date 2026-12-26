<?php

declare(strict_types=1);

namespace App\Validator;

use Override;
use Symfony\Component\Validator\Constraint;

/**
 * Class constraint for form DTOs: the value of `property` must not exist yet in `entityField` of
 * `entityClass`, except for the entity being edited (its id is read from `idProperty` of the DTO). With
 * `entityIdProperty` the id is compared with another one of the found entity (e.g. an account's `person.id`), with
 * `lowercase` the value is compared in lowercase, for fields stored that way (e-mail addresses).
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final class UniqueField extends Constraint
{
    /**
     * @param class-string $entityClass
     * @param list<string>|null $groups
     */
    public function __construct(
        public string $entityClass,
        public string $entityField,
        public string $property,
        public string $idProperty = 'id',
        public string $message = 'validation.unique',
        public bool $lowercase = false,
        public string $entityIdProperty = 'id',
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    #[Override]
    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
