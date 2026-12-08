<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\LegacyImportKeyRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Bookkeeping of the legacy data import (PLAN M16): which record a legacy key was imported into (e.g.
 * "official:42" → person, "hall-slot:2025:7" → venue, "season:2025" → season), so a repeated import updates
 * instead of duplicating.
 */
#[ORM\Entity(repositoryClass: LegacyImportKeyRepository::class)]
final class LegacyImportKey
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    public function __construct(
        #[ORM\Column(name: 'legacy_key', length: 100, unique: true)]
        public private(set) string $key,
        #[ORM\Column(type: UuidType::NAME)]
        public private(set) Uuid $entityId,
    ) {
        $this->id = Uuid::v7();
    }

    public function pointTo(Uuid $entityId): void
    {
        $this->entityId = $entityId;
    }
}
