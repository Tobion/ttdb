<?php

declare(strict_types=1);

namespace App\Form\Club;

use App\Entity\Person;
use App\Validator\UniquePersonEmail;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The data of a player's person a club maintains; everything else (e.g. the name) is changed by the TK.
 */
#[UniquePersonEmail]
final class PlayerPersonData
{
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $email = null;

    #[Assert\Length(max: 30)]
    public ?string $phoneMobile = null;

    public function __construct(
        public readonly Uuid $id,
    ) {}

    public static function fromEntity(Person $person): self
    {
        $data = new self($person->id);
        $data->email = $person->email;
        $data->phoneMobile = $person->phoneMobile;

        return $data;
    }

    public function applyTo(Person $person): void
    {
        $person->changeContact($this->email, $this->phoneMobile, $person->phoneBusiness, $person->phonePrivate);
    }
}
