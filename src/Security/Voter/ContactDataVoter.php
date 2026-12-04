<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\AppUser;
use Override;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * VIEW: see personal contact data (phones, emails, addresses) – logged-in users only (SPEC §3).
 * Use in Twig: `{% if is_granted('CONTACT_DATA_VIEW') %}`.
 *
 * @extends Voter<string, null>
 */
final class ContactDataVoter extends Voter
{
    public const string VIEW = 'CONTACT_DATA_VIEW';

    #[Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute;
    }

    #[Override]
    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        #[\SensitiveParameter]
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        return $token->getUser() instanceof AppUser;
    }
}
