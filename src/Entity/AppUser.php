<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Repository\AppUserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * A login account of a person. Accounts are created by the TK only; login via magic link (M2).
 */
#[ORM\Entity(repositoryClass: AppUserRepository::class)]
#[Auditable]
final class AppUser
{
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

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $lastLoginAt = null;

    public function __construct(Person $person, string $email)
    {
        $this->id = Uuid::v7();
        $this->person = $person;
        $this->changeEmail($email);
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
}
