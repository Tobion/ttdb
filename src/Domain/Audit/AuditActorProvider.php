<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use Symfony\Component\Uid\Uuid;

/**
 * Provides the id of the user who performs the current change (null for system/CLI changes).
 */
interface AuditActorProvider
{
    public function currentActorId(): ?Uuid;
}
