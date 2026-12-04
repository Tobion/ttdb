<?php

declare(strict_types=1);

namespace App\Domain\Audit;

/**
 * Marks a Doctrine entity whose inserts, updates and deletes are recorded in the audit log.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class Auditable {}
