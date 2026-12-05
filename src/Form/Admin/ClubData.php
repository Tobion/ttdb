<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Club\ClubLogoStorage;
use App\Entity\Club;
use App\Form\Club\ClubProfileData;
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

    #[Assert\Valid]
    public ClubProfileData $profile;

    public function __construct()
    {
        $this->profile = new ClubProfileData();
    }

    public static function fromEntity(Club $club): self
    {
        $data = new self();
        $data->id = $club->id;
        $data->number = $club->number;
        $data->name = $club->name;
        $data->shortName = $club->shortName;
        $data->profile = ClubProfileData::fromEntity($club);

        return $data;
    }

    public function applyTo(Club $club, ClubLogoStorage $logos): void
    {
        $club->rename((string) $this->name, (string) $this->shortName);
        $this->profile->applyTo($club, $logos);
    }
}
