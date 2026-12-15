<?php

declare(strict_types=1);

namespace App\Twig;

use App\Domain\Audit\AuditRecordLabels;
use App\Entity\AuditLog;
use Twig\Attribute\AsTwigFunction;

/**
 * Names in the admin's audit log pages; the controller loads them for the whole page beforehand
 * ({@see AuditRecordLabels::prime()}).
 */
final readonly class AuditFunctions
{
    public function __construct(
        private AuditRecordLabels $labels,
    ) {}

    #[AsTwigFunction('audit_record')]
    public function record(AuditLog $log): ?string
    {
        return $this->labels->record($log);
    }

    #[AsTwigFunction('audit_actor')]
    public function actor(AuditLog $log): ?string
    {
        return $this->labels->actor($log);
    }

    /**
     * @return list<string>
     */
    #[AsTwigFunction('audit_fields')]
    public function fields(AuditLog $log): array
    {
        return $this->labels->fields($log);
    }

    /**
     * @return list<array{field: string, old: ?string, new: ?string}>
     */
    #[AsTwigFunction('audit_changes')]
    public function changes(AuditLog $log): array
    {
        return $this->labels->changes($log);
    }
}
