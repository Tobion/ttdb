<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Club;
use App\Validator\UniqueField;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueField(entityClass: Club::class, entityField: 'number', property: 'number', message: 'club.number_unique')]
final class ClubData
{
    public ?Uuid $id = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 32_767)]
    public ?int $number = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    public ?string $shortName = null;

    public static function fromEntity(Club $club): self
    {
        $data = new self();
        $data->id = $club->id;
        $data->number = $club->number;
        $data->name = $club->name;
        $data->shortName = $club->shortName;

        return $data;
    }

    public function applyTo(Club $club): void
    {
        $club->rename((string) $this->name, (string) $this->shortName);
    }
}
