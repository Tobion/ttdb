<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\TournamentGroup;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * VIEW: published groups for everyone, drafts for the TK; REPORT: any logged-in user enters the games not
 * entered yet of a published group – once its season is over only the TK (SPEC §3, as in the league);
 * REPORT_OPEN: whether logged-in users can enter games, whoever asks (sign-in hint for anonymous visitors);
 * EDIT: the TK also corrects entered games and the players' statuses (SPEC §2.3).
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
            default => $isTk && $subject->isPublished() || $user instanceof AppUser && $this->isReportOpen($subject),
        };
    }

    private function isReportOpen(TournamentGroup $group): bool
    {
        return (
            $group->isPublished()
            && $group->round->competition->season->endsOn >= $this->clock->now()->setTime(hour: 0, minute: 0)
        );
    }
}
