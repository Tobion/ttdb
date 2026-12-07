<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\Team;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * EDIT: the club's admins change a team (number, players, captain, venue) until the regular registration
 * deadline and only while the TK has not assigned it to a category or group; the TK always.
 *
 * @extends Voter<string, Team>
 */
final class TeamVoter extends Voter
{
    public const string EDIT = 'TEAM_EDIT';

    public function __construct(
        private readonly ClockInterface $clock,
    ) {}

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::EDIT === $attribute && $subject instanceof Team;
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

        if (!$user instanceof AppUser) {
            return false;
        }

        if ($user->tk) {
            return true;
        }

        return (
            $user->isAdminOf($subject->club)
            && null === $subject->category
            && null === $subject->group
            && $subject->competition->season->isTeamRegistrationOpen($this->clock->now())
        );
    }
}
