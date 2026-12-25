<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Domain\Tournament\GroupEntryRules;
use App\Domain\Tournament\GroupParticipants;
use App\Entity\AppUser;
use App\Entity\TournamentGroup;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * VIEW: published groups for everyone, drafts for the TK; REPORT: the players of a published group, their club admins
 * ({@see GroupParticipants}) and the TK enter and change its results while it is open ({@see GroupEntryRules}), not once
 * its season is over (SPEC §2.3/§3); REPORT_OPEN: whether these users can, whoever asks (sign-in hint for anonymous visitors); EDIT: the TK
 * corrects games and the players' statuses at any time.
 *
 * @extends Voter<string, TournamentGroup>
 */
final class TournamentGroupVoter extends Voter
{
    public const string VIEW = 'TOURNAMENT_GROUP_VIEW';
    public const string REPORT = 'TOURNAMENT_GROUP_REPORT';
    public const string REPORT_OPEN = 'TOURNAMENT_GROUP_REPORT_OPEN';
    public const string EDIT = 'TOURNAMENT_GROUP_EDIT';

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly GroupParticipants $participants,
    ) {}

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::REPORT, self::REPORT_OPEN, self::EDIT], strict: true)
        && $subject instanceof TournamentGroup;
    }

    #[Override]
    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        #[\SensitiveParameter]
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        $user = $token->getUser();
        $isTk = $user instanceof AppUser && $user->tk;

        return match ($attribute) {
            self::VIEW => $subject->isPublished() || $isTk,
            self::EDIT => $isTk && $subject->isPublished(),
            self::REPORT_OPEN => $this->isReportOpen($subject),
            default => $user instanceof AppUser
                && $this->isReportOpen($subject)
                && ($isTk || $this->participants->include($subject, $user)),
        };
    }

    private function isReportOpen(TournamentGroup $group): bool
    {
        $now = $this->clock->now();

        return (
            $group->isPublished()
            && $group->round->competition->season->endsOn >= $now->setTime(hour: 0, minute: 0)
            && GroupEntryRules::isOpen($group, $now)
        );
    }
}
