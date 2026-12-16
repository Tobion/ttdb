<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use App\Entity\AppUser;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The prefilled forms a user has not saved yet, one per match or tournament group (its id), in the session:
 * the upload hands them to the edit page (post/redirect/get). Saving the form keeps the photo.
 */
final readonly class PendingScoresheets
{
    public function __construct(
        private ScoresheetStorage $storage,
    ) {}

    /**
     * A new photo replaces a pending one (e.g. the wrong photo was chosen), whoever uploaded that one.
     */
    public function store(SessionInterface $session, Uuid $id, PendingScoresheet $prefill): void
    {
        $previous = self::narrow($session->get(self::key($id)), PendingScoresheet::class);

        if (null !== $previous?->photo) {
            $this->storage->deleteTemporary($previous->photo);
        }

        $session->set(self::key($id), $prefill);
    }

    /**
     * Only if the given user uploaded it.
     *
     * @template T of PendingScoresheet
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    public function find(SessionInterface $session, Uuid $id, string $class, ?AppUser $user): ?PendingScoresheet
    {
        $prefill = self::narrow($session->get(self::key($id)), $class);

        return null !== $prefill && null !== $user && $prefill->userId === $user->id->toRfc4122() ? $prefill : null;
    }

    /**
     * The form was saved from this prefill: its photo becomes permanent.
     *
     * @return string|null the file name of the permanent photo; null if the temporary photo is gone
     */
    public function complete(SessionInterface $session, Uuid $id, PendingScoresheet $prefill): ?string
    {
        $session->remove(self::key($id));

        return null !== $prefill->photo && $this->storage->hasTemporary($prefill->photo)
            ? $this->storage->promote($prefill->photo)
            : null;
    }

    private static function key(Uuid $id): string
    {
        return 'scoresheet_prefill_' . $id->toRfc4122();
    }

    /**
     * A prefill stored by an older version of its class (before a deployment) lacks newer properties:
     * it is ignored instead of failing on an uninitialised property.
     *
     * @template T of PendingScoresheet
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private static function narrow(mixed $stored, string $class): ?PendingScoresheet
    {
        if (!$stored instanceof $class) {
            return null;
        }

        foreach (new \ReflectionClass($stored)->getProperties() as $property) {
            if (!$property->isInitialized($stored)) {
                return null;
            }
        }

        return $stored;
    }
}
