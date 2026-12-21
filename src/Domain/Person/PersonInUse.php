<?php

declare(strict_types=1);

namespace App\Domain\Person;

use App\Entity\Person;

final class PersonInUse extends \DomainException
{
    public function __construct(
        public readonly Person $person,
        public readonly PersonUses $uses,
    ) {
        parent::__construct(sprintf('Person %s is still in use and cannot be deleted.', $person->id->toRfc4122()));
    }
}
