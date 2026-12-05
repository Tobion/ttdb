<?php

declare(strict_types=1);

namespace App\Form\Match;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * The report form data prefilled from a scoresheet photo, with the fields the user must check.
 */
final readonly class ScoresheetPrefillResult
{
    /**
     * @param list<string> $uncertain field keys: "lineup.A", "doubles.home", "games.3"
     * @param list<TranslatableMessage> $warnings
     */
    public function __construct(
        public MatchReportData $data,
        public array $uncertain,
        public array $warnings,
    ) {}

    public function isUncertain(string $field): bool
    {
        return in_array($field, $this->uncertain, strict: true);
    }
}
