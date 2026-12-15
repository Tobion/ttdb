<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Region;
use App\Validator\UniqueField;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[UniqueField(entityClass: Region::class, entityField: 'slug', property: 'slug', message: 'region.slug_unique')]
final class RegionData
{
    public ?Uuid $id = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    public ?string $name = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    public ?string $shortName = null;

    /** Part of the season slugs (`zh-2027-28`): set once, never changed. */
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: '/^[a-z]{2,20}$/', message: 'region.slug_format')]
    public ?string $slug = null;

    public static function fromEntity(Region $region): self
    {
        $data = new self();
        $data->id = $region->id;
        $data->name = $region->name;
        $data->shortName = $region->shortName;
        $data->slug = $region->slug;

        return $data;
    }

    public function createEntity(): Region
    {
        return new Region((string) $this->name, (string) $this->shortName, (string) $this->slug);
    }

    public function applyTo(Region $region): void
    {
        $region->rename((string) $this->name, (string) $this->shortName);
    }
}
