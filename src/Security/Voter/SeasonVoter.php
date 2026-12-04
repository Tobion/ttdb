<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use App\Entity\Season;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * REGISTER_PLAYERS: clubs register players until the late registration deadline (WR 27.3); afterwards
 * only the TK. Combine with {@see ClubVoter::MANAGE} for the club.
 *
 * @extends Voter<string, Season>
 */
final class SeasonVoter extends Voter
{
    public const string REGISTER_PLAYERS = 'SEASON_REGISTER_PLAYERS';

    public function __construct(
        private readonly ClockInterface $clock,
    ) {}

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::REGISTER_PLAYERS === $attribute && $subject instanceof Season;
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

        return $user->tk || $subject->isRegistrationOpen($this->clock->now());
    }
}
