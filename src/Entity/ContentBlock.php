<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Audit\Auditable;
use App\Domain\Content\ContentKey;
use App\Repository\ContentBlockRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * An editable text of the site in Markdown (SPEC §2.7), e.g. the start page text. Changes are kept
 * in the audit log.
 */
#[ORM\Entity(repositoryClass: ContentBlockRepository::class)]
#[Auditable]
final class ContentBlock
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    public private(set) Uuid $id;

    #[ORM\Column(name: 'content_key', length: 30, unique: true, enumType: ContentKey::class)]
    public private(set) ContentKey $key;

    /** Markdown; null when empty. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $body = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $updatedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    public private(set) ?AppUser $updatedBy = null;

    public function __construct(ContentKey $key)
    {
        $this->id = Uuid::v7();
        $this->key = $key;
    }

    public function rewrite(?string $body, ?AppUser $by, \DateTimeImmutable $at): void
    {
        $body = trim((string) $body);
        $this->body = '' === $body ? null : $body;
        $this->updatedBy = $by;
        $this->updatedAt = $at;
    }
}
