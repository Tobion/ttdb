<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * A ranking tournament evening of the old app: its event number and participants.
 */
final readonly class LegacyEvening
{
    /**
     * @param list<int> $participants licence numbers in position order (Teilnehmer.TlnPos)
     */
    public function __construct(
        public int $event,
        public array $participants,
    ) {}
}
