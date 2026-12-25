<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

/**
 * A proposal can't be made or answered (any more), e.g. because somebody else was faster.
 */
final class ProposalImpossible extends \RuntimeException
{
    private function __construct(
        /** Translation key below "match.proposal.impossible". */
        public readonly string $reason,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function closed(): self
    {
        return new self('closed', 'The proposal is not open any more.');
    }

    public static function datePassed(): self
    {
        return new self('date_passed', 'The proposed date is over.');
    }

    public static function matchClosed(): self
    {
        return new self('match_closed', 'The date of the match cannot be arranged any more.');
    }
}
