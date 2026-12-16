<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Scoresheet\PendingScoresheet;
use App\Entity\AppUser;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The report form data prefilled from a scoresheet photo, with the fields the user must check. Kept in
 * the session until the report is saved ({@see \App\Domain\Scoresheet\PendingScoresheets}).
 */
final readonly class ScoresheetPrefillResult implements PendingScoresheet
{
    /**
     * @param list<string> $uncertain field keys: "lineup.A", "doubles.home", "games.3"
     * @param list<TranslatableMessage> $warnings
     */
    public function __construct(
        public MatchReportData $data,
        public array $uncertain,
        public array $warnings,
        public ?string $photo = null,
        public ?string $userId = null,
    ) {}

    public function withPhoto(string $photo, AppUser $user): self
    {
        return new self($this->data, $this->uncertain, $this->warnings, $photo, $user->id->toRfc4122());
    }

    public function isUncertain(string $field): bool
    {
        return in_array($field, $this->uncertain, strict: true);
    }
}
