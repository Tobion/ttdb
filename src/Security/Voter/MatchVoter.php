<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Domain\Match\MatchStatus;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * VIEW: everyone, except cup matches of an unpublished bracket (draft: TK only, SPEC §2.4);
 * REPORT: any logged-in user enters the report of a visible match without result (SPEC §3);
 * EDIT: the TK corrects results, sets forfeits and changes date/venue at any time.
 *
 * @extends Voter<string, TeamMatch>
 */
final class MatchVoter extends Voter
{
    public const string VIEW = 'MATCH_VIEW';
    public const string REPORT = 'MATCH_REPORT';
    public const string EDIT = 'MATCH_EDIT';

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::REPORT, self::EDIT], strict: true)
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

        if (!$user instanceof AppUser) {
            return false;
        }

        if (self::EDIT === $attribute) {
            return $user->tk;
        }

        return (
            $subject->isPublic()
            && null !== $subject->homeTeam
            && null !== $subject->awayTeam
            && in_array($subject->status, [MatchStatus::Scheduled, MatchStatus::Postponed], strict: true)
        );
    }
}
