<?php

declare(strict_types=1);

namespace App\Domain\Cup;

/**
 * The bracket can't be (re)built or published; the reason is a key of the "admin" translation domain
 * (`cup.impossible_reason.<reason>`) for the TK, the message stays English for logs.
 */
final class CupDrawImpossible extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }
}
