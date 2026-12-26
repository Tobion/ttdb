<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\PlayerRegistration;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * EDIT_PERSON: see and change the contact data of a registered player – the club's admins and the TK, until the season
 * is over, also after the registration deadlines. A player who already has a licence only once the TK has confirmed the
 * registration: clubs can register any existing player, which must not reveal the data of other clubs' players.
 *
 * @extends Voter<string, PlayerRegistration>
 */
final class PlayerRegistrationVoter extends Voter
{
    public const string EDIT_PERSON = 'PLAYER_REGISTRATION_EDIT_PERSON';

    public function __construct(
        private readonly ClockInterface $clock,
    ) {}

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::EDIT_PERSON === $attribute && $subject instanceof PlayerRegistration;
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

        if (!$user instanceof AppUser || $subject->season->endsOn < $this->clock->now()->setTime(hour: 0, minute: 0)) {
            return false;
        }

        return (
            $user->tk
            || $user->isAdminOf($subject->club)
            && ($subject->confirmed || null === $subject->player->licenceNumber)
        );
    }
}
