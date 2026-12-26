<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\AppUserRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Override;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

/**
 * A login account of a person, created by the TK or, for players and captains, when they first log in
 * ({@see \App\Domain\Account\PlayerAccountCreator}); login via magic link.
 *
 * Roles: every account has ROLE_USER, TK members ROLE_TK, club admins ROLE_CLUB_ADMIN.
 * Which club a club admin may manage is decided by {@see \App\Security\Voter\ClubVoter}.
 */
#[ORM\Entity(repositoryClass: AppUserRepository::class)]
#[Auditable(ignoredFields: ['lastLoginAt'])]
final class AppUser implements UserInterface
{
    public const string ROLE_USER = 'ROLE_USER';
    public const string ROLE_CLUB_ADMIN = 'ROLE_CLUB_ADMIN';
    public const string ROLE_TK = 'ROLE_TK';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    public private(set) Person $person;

    /** Login email, stored lowercase. */
    #[ORM\Column(length: 180, unique: true)]
    public private(set) string $email;

    /** Member of the Firmensport TK (full admin rights). */
    #[ORM\Column(name: 'is_tk')]
    public private(set) bool $tk = false;

    /**
     * Part of the login link signature: a successful login invalidates all outstanding links.
     */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $lastLoginAt = null;

    /** @var Collection<int, ClubAdmin> */
    #[ORM\OneToMany(targetEntity: ClubAdmin::class, mappedBy: 'user', cascade: ['persist'], orphanRemoval: true)]
    public private(set) Collection $clubAdmins;

    public function __construct(Person $person, string $email)
    {
        $this->id = Uuid::v7();
        $this->person = $person;
        $this->clubAdmins = new ArrayCollection();
        $this->changeEmail($email);
    }

    /**
     * The account belongs to another record of the same person (merging duplicates).
     */
    public function moveTo(Person $person): void
    {
        $this->person = $person;
    }

    public function changeEmail(string $email): void
    {
        $email = mb_strtolower(trim($email));

        if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException(sprintf('Invalid email address "%s".', $email));
        }

        $this->email = $email;
    }

    public function grantTk(bool $tk = true): void
    {
        $this->tk = $tk;
    }

    public function recordLogin(\DateTimeImmutable $at): void
    {
        $this->lastLoginAt = $at;
    }

    public function makeAdminOf(Club $club): ClubAdmin
    {
        foreach ($this->clubAdmins as $clubAdmin) {
            if ($clubAdmin->club->id->equals($club->id)) {
                return $clubAdmin;
            }
        }

        $clubAdmin = new ClubAdmin($this, $club);
        $this->clubAdmins->add($clubAdmin);

        return $clubAdmin;
    }

    public function removeAdminOf(Club $club): void
    {
        foreach ($this->clubAdmins as $clubAdmin) {
            if (!$clubAdmin->club->id->equals($club->id)) {
                continue;
            }

            $this->clubAdmins->removeElement($clubAdmin);
        }
    }

    /**
     * @return list<Club>
     */
    public function administeredClubs(): array
    {
        return array_values($this->clubAdmins->map(static fn(ClubAdmin $admin): Club => $admin->club)->toArray());
    }

    public function isAdminOf(Club $club): bool
    {
        return $this->clubAdmins->exists(static fn(int $_, ClubAdmin $admin): bool => $admin
            ->club
            ->id
            ->equals($club->id));
    }

    #[Override]
    public function getRoles(): array
    {
        $roles = [self::ROLE_USER];

        if (!$this->clubAdmins->isEmpty()) {
            $roles[] = self::ROLE_CLUB_ADMIN;
        }

        if ($this->tk) {
            $roles[] = self::ROLE_TK;
        }

        return $roles;
    }

    /**
     * @return non-empty-string
     */
    #[Override]
    public function getUserIdentifier(): string
    {
        if ('' === $this->email) {
            throw new \LogicException('A user must have an email address.');
        }

        return $this->email;
    }
}
