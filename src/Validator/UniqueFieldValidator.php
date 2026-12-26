<?php

declare(strict_types=1);

namespace App\Validator;

use Doctrine\Persistence\ManagerRegistry;
use Override;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class UniqueFieldValidator extends ConstraintValidator
{
    private readonly PropertyAccessorInterface $accessor;

    public function __construct(
        private readonly ManagerRegistry $registry,
    ) {
        $this->accessor = PropertyAccess::createPropertyAccessor();
    }

    #[Override]
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof UniqueField) {
            throw new UnexpectedTypeException($constraint, UniqueField::class);
        }

        if (!is_object($value)) {
            return;
        }

        $fieldValue = self::comparable($this->accessor->getValue($value, $constraint->property));

        if (null === $fieldValue || '' === $fieldValue) {
            return;
        }

        if ($constraint->lowercase && is_string($fieldValue)) {
            $fieldValue = mb_strtolower(trim($fieldValue));
        }

        $existing = $this->registry
            ->getRepository($constraint->entityClass)
            ->findOneBy([$constraint->entityField => $fieldValue]);

        if (null === $existing || $this->isSameEntity($value, $existing, $constraint)) {
            return;
        }

        $this->context->buildViolation($constraint->message)->atPath($constraint->property)->addViolation();
    }

    private function isSameEntity(object $data, object $existing, UniqueField $constraint): bool
    {
        if (!$this->accessor->isReadable($data, $constraint->idProperty)) {
            return false;
        }

        $ownId = self::comparable($this->accessor->getValue($data, $constraint->idProperty));
        $existingId = self::comparable($this->accessor->getValue($existing, $constraint->entityIdProperty));

        return $ownId instanceof Uuid && $existingId instanceof Uuid && $ownId->equals($existingId);
    }

    private static function comparable(mixed $value): int|string|object|null
    {
        return match (true) {
            null === $value, is_int($value), is_string($value), is_object($value) => $value,
            default => throw new \UnexpectedValueException(sprintf(
                'Cannot check uniqueness of a %s value.',
                get_debug_type($value),
            )),
        };
    }
}
