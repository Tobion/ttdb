<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Entity\AppUser;
use App\Entity\TeamMatch;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The report form data prefilled from a scoresheet photo, with the fields the user must check. Kept in
 * the session until the report is saved (then the photo is attached to the match).
 */
final readonly class ScoresheetPrefillResult
{
    /**
     * @param list<string> $uncertain field keys: "lineup.A", "doubles.home", "games.3"
     * @param list<TranslatableMessage> $warnings
     */
    public function __construct(
        public MatchReportData $data,
        public array $uncertain,
        public array $warnings,
        /** temporary photo ({@see \App\Domain\Scoresheet\ScoresheetStorage}), kept when the report is saved */
        public ?string $photo = null,
        /** who uploaded it: the session survives a logout/login on a shared device */
        public ?string $userId = null,
    ) {}

    public function withPhoto(string $photo, AppUser $user): self
    {
        return new self($this->data, $this->uncertain, $this->warnings, $photo, $user->id->toRfc4122());
    }

    /**
     * Session key under which the upload hands the result to the edit page (post/redirect/get).
     */
    public static function sessionKey(TeamMatch $match): string
    {
        return 'scoresheet_prefill_' . $match->id->toRfc4122();
    }

    /**
     * The pending prefill of a match in the session (after an upload, until saved or replaced) – only if
     * the given user uploaded it.
     */
    public static function fromSession(SessionInterface $session, TeamMatch $match, ?AppUser $user): ?self
    {
        $prefill = self::narrow($session->get(self::sessionKey($match)));

        return null !== $prefill && null !== $user && $prefill->userId === $user->id->toRfc4122() ? $prefill : null;
    }

    /**
     * The pending prefill of a match in the session, whoever uploaded it (to discard its photo when it is
     * replaced) – use {@see fromSession()} to show it.
     */
    public static function anyFromSession(SessionInterface $session, TeamMatch $match): ?self
    {
        return self::narrow($session->get(self::sessionKey($match)));
    }

    public function isUncertain(string $field): bool
    {
        return in_array($field, $this->uncertain, strict: true);
    }

    /**
     * A prefill stored by an older version of this class (before a deployment) lacks newer properties:
     * it is ignored instead of failing on an uninitialised property.
     */
    private static function narrow(mixed $stored): ?self
    {
        if (!$stored instanceof self) {
            return null;
        }

        foreach (new \ReflectionClass(self::class)->getProperties() as $property) {
            if (!$property->isInitialized($stored)) {
                return null;
            }
        }

        return $stored;
    }
}
