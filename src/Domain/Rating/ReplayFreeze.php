<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * Where the replay starts (SPEC §2.5, §2.9): the ratings are frozen up to and including this day.
 */
final readonly class ReplayFreeze
{
    public function __construct(
        /** The last frozen day: the replay covers the days after it. */
        public \DateTimeImmutable $frozenOn,
        /** When it was frozen: a reset entry valid by the frozen day but set later has not been applied yet. */
        public \DateTimeImmutable $frozenAt,
    ) {}
}
