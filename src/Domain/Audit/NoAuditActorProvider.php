<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use Override;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Uid\Uuid;

/**
 * Used until authentication exists (M2): changes are recorded without an actor.
 */
#[AsAlias(AuditActorProvider::class)]
final readonly class NoAuditActorProvider implements AuditActorProvider
{
    #[Override]
    public function currentActorId(): ?Uuid
    {
        return null;
    }
}
