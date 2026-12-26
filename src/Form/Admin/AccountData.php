<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\AppUser;
use App\Entity\Club;
use App\Entity\Person;
use App\Validator\UniqueField;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[UniqueField(
    entityClass: AppUser::class,
    entityField: 'email',
    property: 'email',
    message: 'account.email_unique',
    lowercase: true,
)]
#[UniqueField(
    entityClass: Person::class,
    entityField: 'email',
    property: 'email',
    idProperty: 'person.id',
    message: 'account.email_of_other_person',
    lowercase: true,
)]
#[UniqueField(entityClass: AppUser::class, entityField: 'person', property: 'person', message: 'account.person_unique')]
final class AccountData
{
    public ?Uuid $id = null;

    /** Existing person (e.g. a player); if empty, a new person is created from the names below. */
    public ?Person $person = null;

    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    public bool $tk = false;

    /** @var list<Club> */
    public array $clubs = [];

    public static function fromEntity(AppUser $user): self
    {
        $data = new self();
        $data->id = $user->id;
        $data->person = $user->person;
        $data->email = $user->email;
        $data->tk = $user->tk;
        $data->clubs = $user->administeredClubs();

        return $data;
    }

    #[Assert\Callback]
    public function validatePerson(ExecutionContextInterface $context): void
    {
        if (null !== $this->id || null !== $this->person) {
            return;
        }

        foreach (['firstName' => $this->firstName, 'lastName' => $this->lastName] as $property => $value) {
            if (null !== $value && '' !== trim($value)) {
                continue;
            }

            $context->buildViolation('account.name_required')->atPath($property)->addViolation();
        }
    }

    public function personToUse(): Person
    {
        return $this->person ?? new Person((string) $this->firstName, (string) $this->lastName);
    }
}
