<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\ClubRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A company sports club (Verein), e.g. "TTC Swiss Life" with short name "Swiss Life" used for team names.
 * Not season-scoped; the slug stays stable for URLs even if the club is renamed.
 */
#[ORM\Entity(repositoryClass: ClubRepository::class)]
#[Auditable]
final class Club
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    /** Club number (legacy "ClNr"). */
    #[ORM\Column(type: Types::SMALLINT, unique: true)]
    public private(set) int $number;

    #[ORM\Column(length: 100)]
    public private(set) string $name;

    #[ORM\Column(length: 50)]
    public private(set) string $shortName;

    #[ORM\Column(length: 60, unique: true)]
    public private(set) string $slug;

    /** Club website (http/https URL). */
    #[ORM\Column(length: 255, nullable: true)]
    public private(set) ?string $homepage = null;

    /** File name of the logo, see {@see \App\Domain\Club\ClubLogoStorage}. */
    #[ORM\Column(length: 100, nullable: true)]
    public private(set) ?string $logo = null;

    /** Id in the legacy database, for the later import of past seasons. */
    #[ORM\Column(nullable: true, unique: true)]
    public private(set) ?int $legacyId = null;

    /** @var Collection<int, Venue> */
    #[ORM\OneToMany(targetEntity: Venue::class, mappedBy: 'club')]
    #[ORM\OrderBy(['name' => 'ASC'])]
    public private(set) Collection $venues;

    public function __construct(int $number, string $name, string $shortName, string $slug)
    {
        if ($number < 1) {
            throw new \InvalidArgumentException('The club number must be positive.');
        }

        $this->id = Uuid::v7();
        $this->number = $number;
        $this->slug = $slug;
        $this->venues = new ArrayCollection();
        $this->rename($name, $shortName);
    }

    public function rename(string $name, string $shortName): void
    {
        $name = trim($name);
        $shortName = trim($shortName);

        if ('' === $name || '' === $shortName) {
            throw new \InvalidArgumentException('Club name and short name must not be empty.');
        }

        $this->name = $name;
        $this->shortName = $shortName;
    }

    public function changeHomepage(?string $homepage): void
    {
        $homepage = trim((string) $homepage);

        if ('' !== $homepage && !preg_match('~^https?://~i', $homepage)) {
            throw new \InvalidArgumentException('The homepage must be an http(s) URL.');
        }

        $this->homepage = '' === $homepage ? null : $homepage;
    }

    /**
     * @internal use {@see \App\Domain\Club\ClubLogoStorage}, which also stores the file
     */
    public function changeLogo(?string $logo): void
    {
        $this->logo = $logo;
    }

    public function linkLegacyId(int $legacyId): void
    {
        $this->legacyId = $legacyId;
    }
}
