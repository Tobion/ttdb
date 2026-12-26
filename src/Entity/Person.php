<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Person\Gender;
use App\Entity\Embeddable\Address;
use App\Repository\PersonRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A natural person: player, captain, club admin or TK member. Contact data is private
 * and only shown to logged-in users.
 */
#[ORM\Entity(repositoryClass: PersonRepository::class)]
#[ORM\Index(name: 'person_name_idx', columns: ['last_name', 'first_name'])]
#[ORM\UniqueConstraint(name: 'person_email', columns: ['email'])]
#[Auditable]
final class Person
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Column(length: 100)]
    public private(set) string $firstName;

    #[ORM\Column(length: 100)]
    public private(set) string $lastName;

    /** Stored lowercase; belongs to one person only, so it identifies the person (SPEC §2.1, §3). */
    #[ORM\Column(length: 180, nullable: true)]
    public private(set) ?string $email = null;

    #[ORM\Column(length: 30, nullable: true)]
    public private(set) ?string $phoneMobile = null;

    #[ORM\Column(length: 30, nullable: true)]
    public private(set) ?string $phoneBusiness = null;

    #[ORM\Column(length: 30, nullable: true)]
    public private(set) ?string $phonePrivate = null;

    #[ORM\Column(length: 100, nullable: true)]
    public private(set) ?string $company = null;

    #[ORM\Column(length: 100, nullable: true)]
    public private(set) ?string $department = null;

    #[ORM\Embedded(class: Address::class)]
    public private(set) Address $address;

    /** Only needed later for ladies/senior/veteran categories (WR 24). */
    #[ORM\Column(length: 10, nullable: true, enumType: Gender::class)]
    public private(set) ?Gender $gender = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    public private(set) ?int $birthYear = null;

    public function __construct(string $firstName, string $lastName)
    {
        $this->id = Uuid::v7();
        $this->address = new Address();
        $this->rename($firstName, $lastName);
    }

    /** "Tobias Muster" */
    public string $fullName {
        get => $this->firstName . ' ' . $this->lastName;
    }

    /** "Muster, Tobias" – as used in lists and match reports. */
    public string $sortName {
        get => $this->lastName . ', ' . $this->firstName;
    }

    public function rename(string $firstName, string $lastName): void
    {
        $firstName = trim($firstName);
        $lastName = trim($lastName);

        if ('' === $firstName || '' === $lastName) {
            throw new \InvalidArgumentException('First and last name must not be empty.');
        }

        $this->firstName = $firstName;
        $this->lastName = $lastName;
    }

    public function changeContact(
        ?string $email = null,
        ?string $phoneMobile = null,
        ?string $phoneBusiness = null,
        ?string $phonePrivate = null,
    ): void {
        $this->email = self::normalizeEmail($email);
        $this->phoneMobile = self::emptyToNull($phoneMobile);
        $this->phoneBusiness = self::emptyToNull($phoneBusiness);
        $this->phonePrivate = self::emptyToNull($phonePrivate);
    }

    public function changeEmployer(?string $company, ?string $department): void
    {
        $this->company = self::emptyToNull($company);
        $this->department = self::emptyToNull($department);
    }

    public function changeAddress(Address $address): void
    {
        $this->address = $address;
    }

    /**
     * Takes over what this person lacks from another record of the same person (a duplicate about to be deleted):
     * only empty fields are filled, existing values are kept. The address is taken as a whole if this one is empty.
     */
    public function completeFrom(self $other): void
    {
        $this->email ??= $other->email;
        $this->phoneMobile ??= $other->phoneMobile;
        $this->phoneBusiness ??= $other->phoneBusiness;
        $this->phonePrivate ??= $other->phonePrivate;
        $this->company ??= $other->company;
        $this->department ??= $other->department;
        $this->gender ??= $other->gender;
        $this->birthYear ??= $other->birthYear;

        if ($this->address->isEmpty()) {
            $this->address = $other->address;
        }
    }

    public function changeDemographics(?Gender $gender, ?int $birthYear): void
    {
        if (null !== $birthYear && ($birthYear < 1900 || $birthYear > 2100)) {
            throw new \InvalidArgumentException(sprintf('Invalid birth year %d.', $birthYear));
        }

        $this->gender = $gender;
        $this->birthYear = $birthYear;
    }

    private static function normalizeEmail(?string $email): ?string
    {
        $email = self::emptyToNull($email);

        return null === $email ? null : mb_strtolower($email);
    }

    private static function emptyToNull(?string $value): ?string
    {
        $value = null === $value ? null : trim($value);

        return '' === $value ? null : $value;
    }
}
