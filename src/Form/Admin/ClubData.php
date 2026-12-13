<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Club\ClubLogoStorage;
use App\Entity\Club;
use App\Entity\Region;
use App\Form\Club\ClubProfileData;
use App\Validator\UniqueField;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueField(
    entityClass: Club::class,
    entityField: 'legacyId',
    property: 'legacyId',
    message: 'club.legacy_id_unique',
)]
final class ClubData
{
    public ?Uuid $id = null;

    #[Assert\NotNull]
    public ?Region $region = null;

    /** Club number in the legacy system, optional */
    #[Assert\Positive]
    public ?int $legacyId = null;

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
        $data->region = $club->region;
        $data->legacyId = $club->legacyId;
        $data->name = $club->name;
        $data->shortName = $club->shortName;
        $data->profile = ClubProfileData::fromEntity($club);

        return $data;
    }

    public function applyTo(Club $club, ClubLogoStorage $logos): void
    {
        $club->moveToRegion($this->region ?? throw new \LogicException('Validated form data is incomplete.'));
        $club->rename((string) $this->name, (string) $this->shortName);
        $club->changeLegacyId($this->legacyId);
        $this->profile->applyTo($club, $logos);
    }
}
