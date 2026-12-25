<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Domain\Match\MatchParticipants;
use App\Domain\Match\MatchStatus;
use App\Domain\MatchDate\ActingTeam;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * VIEW: everyone, except cup matches of an unpublished bracket (draft: TK only, SPEC §2.4);
 * REPORT: the players of both clubs, the captains, the club admins ({@see MatchParticipants}) and the TK enter the report
 * of a visible match without result (SPEC §3) – not any more once its season is over (e.g. old seasons imported without
 * all results); then only the TK (EDIT);
 * REPORT_OPEN: whether these users can enter the report, whoever asks (sign-in hint for anonymous visitors);
 * AMEND: the user who entered the report changes it within 30 minutes (SPEC §2.2.3, {@see TeamMatch::amendableUntil()});
 * ARRANGE_DATE: the players and captains of both teams, the admins of their clubs and the TK see the page on which the
 * teams agree on a (new) date, as long as there is no result (SPEC §2.2.5, §2.4);
 * PROPOSE_DATE: the same for proposing dates to the other team – without the TK, which sets the date directly;
 * EDIT: the TK corrects results, sets forfeits and changes date/venue at any time.
 *
 * @extends Voter<string, TeamMatch>
 */
final class MatchVoter extends Voter
{
    public const string VIEW = 'MATCH_VIEW';
    public const string REPORT = 'MATCH_REPORT';
    public const string REPORT_OPEN = 'MATCH_REPORT_OPEN';
    public const string AMEND = 'MATCH_AMEND';
    public const string ARRANGE_DATE = 'MATCH_ARRANGE_DATE';
    public const string PROPOSE_DATE = 'MATCH_PROPOSE_DATE';
    public const string EDIT = 'MATCH_EDIT';

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly MatchParticipants $participants,
    ) {}

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array(
            $attribute,
            [
                self::VIEW,
                self::REPORT,
                self::REPORT_OPEN,
                self::AMEND,
                self::ARRANGE_DATE,
                self::PROPOSE_DATE,
                self::EDIT,
            ],
            strict: true,
        )
        && $subject instanceof TeamMatch;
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

        if (self::VIEW === $attribute) {
            return $subject->isPublic() || $isTk;
        }

        if (self::REPORT_OPEN === $attribute) {
            return $this->isReportOpen($subject);
        }

        if (!$user instanceof AppUser) {
            return false;
        }

        if (self::EDIT === $attribute) {
            return $user->tk;
        }

        if (self::AMEND === $attribute) {
            return $subject->isAmendableBy($user, $this->clock->now());
        }

        if (self::ARRANGE_DATE === $attribute) {
            return $this->isDateOpen($subject) && ($user->tk || null !== ActingTeam::of($subject, $user));
        }

        if (self::PROPOSE_DATE === $attribute) {
            return $this->isDateOpen($subject) && null !== ActingTeam::of($subject, $user);
        }

        return $this->isReportOpen($subject) && ($user->tk || $this->participants->include($subject, $user));
    }

    private function isDateOpen(TeamMatch $match): bool
    {
        return $match->isDateArrangeable() && $this->isReportOpen($match);
    }

    private function isReportOpen(TeamMatch $match): bool
    {
        return (
            $match->isPublic()
            && null !== $match->homeTeam
            && null !== $match->awayTeam
            && in_array($match->status, [MatchStatus::Scheduled, MatchStatus::Postponed], strict: true)
            && $match->competition->season->endsOn >= $this->clock->now()->setTime(hour: 0, minute: 0)
        );
    }
}
