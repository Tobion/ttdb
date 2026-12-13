<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\RegionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A region (SPEC §2.9), e.g. "SFFS Tischtennis Region Zürich": seasons and clubs belong to one. The slug is part of
 * the season slugs (`zh-2027-28`), so it never changes.
 */
#[ORM\Entity(repositoryClass: RegionRepository::class)]
#[Auditable]
final class Region
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Column(length: 100)]
    public private(set) string $name;

    #[ORM\Column(length: 50)]
    public private(set) string $shortName;

    #[ORM\Column(length: 20, unique: true)]
    public private(set) string $slug;

    public function __construct(string $name, string $shortName, string $slug)
    {
        if (1 !== preg_match('/^[a-z]{2,20}$/', $slug)) {
            throw new \InvalidArgumentException('A region slug consists of 2–20 lowercase letters.');
        }

        $this->id = Uuid::v7();
        $this->slug = $slug;
        $this->rename($name, $shortName);
    }

    public function rename(string $name, string $shortName): void
    {
        $name = trim($name);
        $shortName = trim($shortName);

        if ('' === $name || '' === $shortName) {
            throw new \InvalidArgumentException('Region name and short name must not be empty.');
        }

        $this->name = $name;
        $this->shortName = $shortName;
    }
}
