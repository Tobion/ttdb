<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Entity\Classification;
use App\Entity\Person;
use App\Validator\UniqueField;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueField(
    entityClass: Person::class,
    entityField: 'email',
    property: 'email',
    message: 'club_admin.player_email_unique',
    lowercase: true,
)]
final class NewPlayerData
{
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

    /** Provisional classification by the club; an STT classification has to be adopted (WR 28.2). */
    #[Assert\NotNull]
    #[Assert\Range(min: Classification::MIN_VALUE, max: Classification::MAX_VALUE)]
    public ?int $classification = null;

    public function createPerson(): Person
    {
        $person = new Person((string) $this->firstName, (string) $this->lastName);
        $person->changeContact(email: $this->email, phoneMobile: $this->phoneMobile);

        return $person;
    }
}
