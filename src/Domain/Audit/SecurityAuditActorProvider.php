<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Entity\AppUser;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\Uid\Uuid;

/**
 * The logged-in user is the actor; changes made without login (CLI, fixtures) have no actor.
 */
#[AsAlias(AuditActorProvider::class)]
final readonly class SecurityAuditActorProvider implements AuditActorProvider
{
    public function __construct(
        private Security $security,
    ) {}

    #[Override]
    public function currentActorId(): ?Uuid
    {
        $user = $this->security->getUser();

        return $user instanceof AppUser ? $user->id : null;
    }
}
