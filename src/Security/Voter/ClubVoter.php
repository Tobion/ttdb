<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\Club;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * MANAGE: maintain a club's players, teams and venues – its club admins (TK-Chefs) and the TK.
 *
 * @extends Voter<string, Club>
 */
final class ClubVoter extends Voter
{
    public const string MANAGE = 'CLUB_MANAGE';

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MANAGE === $attribute && $subject instanceof Club;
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

        return $user instanceof AppUser && ($user->tk || $user->isAdminOf($subject));
    }
}
