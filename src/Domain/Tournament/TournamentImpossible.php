<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

/**
 * A tournament step that cannot be done; the reason is a key of the translation domains
 * (`tournament.impossible_reason.<reason>`), the message stays English for logs.
 */
final class TournamentImpossible extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
