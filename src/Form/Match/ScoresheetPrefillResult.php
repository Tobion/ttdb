<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\TeamMatch;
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

    /**
     * Session key under which the upload hands the result to the edit page (post/redirect/get).
     */
    public static function sessionKey(TeamMatch $match): string
    {
        return 'scoresheet_prefill_' . $match->id->toRfc4122();
    }

    public function isUncertain(string $field): bool
    {
        return in_array($field, $this->uncertain, strict: true);
    }
}
