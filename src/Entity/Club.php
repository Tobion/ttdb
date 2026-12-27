<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\ClubRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use SortDirection;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A company sports club (Verein), e.g. "TTC Swiss Life" with short name "Swiss Life" used for team names.
 * Not season-scoped; the slug stays stable for URLs even if the club is renamed.
 */
#[ORM\Entity(repositoryClass: ClubRepository::class)]
#[ORM\UniqueConstraint(name: 'club_region_legacy_id', columns: ['region_id', 'legacy_id'])]
#[Auditable]
final class Club
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    public private(set) Region $region;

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

    /** Club number in the legacy system ("ClNr"), for the later import of past seasons; optional. */
    /** The club number of the region's legacy app (unique per region). */
    #[ORM\Column(nullable: true)]
    public private(set) ?int $legacyId = null;

    /** @var Collection<int, Venue> */
    #[ORM\OneToMany(targetEntity: Venue::class, mappedBy: 'club')]
    #[ORM\OrderBy(['name' => SortDirection::Ascending])]
    public private(set) Collection $venues;

    public function __construct(Region $region, string $name, string $shortName, string $slug)
    {
        $this->id = Uuid::v7();
        $this->region = $region;
        $this->slug = $slug;
        $this->venues = new ArrayCollection();
        $this->rename($name, $shortName);
    }

    /**
     * A new URL slug (old links to the club and its teams stop working): see {@see \App\Domain\Club\ClubSlugUpdate}.
     */
    /**
     * Moves the club to another region (TK) – its seasons stay where they are.
     */
    public function moveToRegion(Region $region): void
    {
        $this->region = $region;
    }

    public function changeSlug(string $slug): void
    {
        if ('' === trim($slug)) {
            throw new \InvalidArgumentException('The slug must not be empty.');
        }

        $this->slug = $slug;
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
     * The homepage's domain as link text, without "www." ("example.ch" of "https://www.example.ch/sport/tt").
     */
    public function homepageDomain(): ?string
    {
        if (null === $this->homepage) {
            return null;
        }

        $host = parse_url($this->homepage, \PHP_URL_HOST);

        return is_string($host)
            ? (string) preg_replace('~^www\.~', replacement: '', subject: strtolower($host))
            : $this->homepage;
    }

    /**
     * @internal use {@see \App\Domain\Club\ClubLogoStorage}, which also stores the file
     */
    public function changeLogo(?string $logo): void
    {
        $this->logo = $logo;
    }

    public function changeLegacyId(?int $legacyId): void
    {
        if (null !== $legacyId && $legacyId < 1) {
            throw new \InvalidArgumentException('The legacy id must be positive.');
        }

        $this->legacyId = $legacyId;
    }
}
