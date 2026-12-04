<?php

declare(strict_types=1);

namespace App\Domain\Match;

/**
 * A set or game score that violates the table tennis rules or cannot be parsed. The message key is
 * translated in the "validators" domain (e.g. for match report form errors).
 */
final class InvalidScore extends \DomainException
{
    /**
     * @param array<string, string|int> $parameters
     */
    public function __construct(
        public readonly string $messageKey,
        public readonly array $parameters = [],
    ) {
        parent::__construct($messageKey);
    }
}
