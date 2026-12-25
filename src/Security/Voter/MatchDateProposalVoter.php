<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\MatchDateProposal;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * An open date proposal of a cup match (SPEC §2.4) – ANSWER: accept a date or decline, for the other team; WITHDRAW: for
 * the proposing team. Somebody who represents both teams (admin of their common club) may do both.
 *
 * @extends Voter<string, MatchDateProposal>
 */
final class MatchDateProposalVoter extends Voter
{
    public const string ANSWER = 'MATCH_DATE_PROPOSAL_ANSWER';
    public const string WITHDRAW = 'MATCH_DATE_PROPOSAL_WITHDRAW';

    public function __construct(
        private readonly AccessDecisionManagerInterface $accessDecisionManager,
    ) {}

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::ANSWER, self::WITHDRAW], strict: true)
        && $subject instanceof MatchDateProposal;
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

        if (
            !$user instanceof AppUser
            || !$subject->isOpen()
            || !$this->accessDecisionManager->decide($token, [MatchVoter::ARRANGE_DATE], $subject->match)
        ) {
            return false;
        }

        $team = self::ANSWER === $attribute ? $subject->answeringTeam() : $subject->team;

        return true === $team?->isRepresentedBy($user);
    }
}
