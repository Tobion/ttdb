<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Person;
use App\Form\AddressData;
use App\Validator\UniqueField;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueField(
    entityClass: Person::class,
    entityField: 'email',
    property: 'email',
    message: 'person.email_unique',
    lowercase: true,
)]
final class PersonData
{
    public ?Uuid $id = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $firstName = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $lastName = null;

    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: 30)]
    public ?string $phoneMobile = null;

    #[Assert\Length(max: 30)]
    public ?string $phoneBusiness = null;

    #[Assert\Length(max: 30)]
    public ?string $phonePrivate = null;

    #[Assert\Length(max: 100)]
    public ?string $company = null;

    #[Assert\Length(max: 100)]
    public ?string $department = null;

    #[Assert\Valid]
    public AddressData $address;

    public function __construct()
    {
        $this->address = new AddressData();
    }

    public static function fromEntity(Person $person): self
    {
        $data = new self();
        $data->id = $person->id;
        $data->firstName = $person->firstName;
        $data->lastName = $person->lastName;
        $data->email = $person->email;
        $data->phoneMobile = $person->phoneMobile;
        $data->phoneBusiness = $person->phoneBusiness;
        $data->phonePrivate = $person->phonePrivate;
        $data->company = $person->company;
        $data->department = $person->department;
        $data->address = AddressData::fromAddress($person->address);

        return $data;
    }

    public function createEntity(): Person
    {
        $person = new Person((string) $this->firstName, (string) $this->lastName);
        $this->applyTo($person);

        return $person;
    }

    public function applyTo(Person $person): void
    {
        $person->rename((string) $this->firstName, (string) $this->lastName);
        $person->changeContact($this->email, $this->phoneMobile, $this->phoneBusiness, $this->phonePrivate);
        $person->changeEmployer($this->company, $this->department);
        $person->changeAddress($this->address->toAddress());
    }
}
