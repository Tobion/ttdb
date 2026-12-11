<?php

declare(strict_types=1);

namespace App\Domain\Rating;

use App\Entity\Classification;
use App\Entity\EloRange;
use App\Entity\Game;
use App\Entity\GamePlayer;
use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Psr\Log\LoggerInterface;

/**
 * Recalculates the ratings after every flush that changes what they depend on (SPEC §2.5): results, match
 * and group dates and statuses, tournament statuses, classifications, Elo ranges, seasons.
 *
 * The replay runs right after the flush has been committed (Doctrine has no hook between writing and
 * committing): it is idempotent and reads all committed results, so a failed recalculation is only logged
 * and repaired by the next one (or `app:rating:recalculate`).
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class RatingTrigger
{
    private const array RELEVANT = [
        Game::class,
        GamePlayer::class,
        TeamMatch::class,
        TournamentGroup::class,
        TournamentGroupEntry::class,
        Classification::class,
        EloRange::class,
        Season::class,
    ];

    private bool $dirty = false;
    private int $deferred = 0;
    private bool $running = false;

    public function __construct(
        private readonly RatingRecalculator $recalculator,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Runs the callback with one recalculation at the end instead of one per flush – for bulk operations
     * like the import of legacy seasons.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function deferred(callable $callback): mixed
    {
        ++$this->deferred;

        try {
            $result = $callback();
        } finally {
            --$this->deferred;
        }

        $this->recalculateIfDirty();

        return $result;
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->dirty) {
            return;
        }

        $unitOfWork = $args->getObjectManager()->getUnitOfWork();

        foreach ([
            ...$unitOfWork->getScheduledEntityInsertions(),
            ...$unitOfWork->getScheduledEntityUpdates(),
            ...$unitOfWork->getScheduledEntityDeletions(),
        ] as $entity) {
            if (!in_array($entity::class, self::RELEVANT, strict: true)) {
                continue;
            }

            $this->dirty = true;

            return;
        }
    }

    public function postFlush(): void
    {
        $this->recalculateIfDirty();
    }

    private function recalculateIfDirty(): void
    {
        if (!$this->dirty || $this->deferred > 0 || $this->running) {
            return;
        }

        $this->dirty = false;
        $this->running = true;

        try {
            $this->recalculator->recalculate();
        } catch (\Throwable $exception) {
            $this->logger->error('Rating recalculation failed: {message}', [
                'message' => $exception->getMessage(),
                'exception' => $exception,
            ]);
        } finally {
            $this->running = false;
        }
    }
}
