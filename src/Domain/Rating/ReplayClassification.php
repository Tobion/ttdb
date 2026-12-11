<?php

declare(strict_types=1);

namespace App\Domain\Rating;

/**
 * A classification history entry as the replay needs it.
 */
final readonly class ReplayClassification
{
    public function __construct(
        public string $id,
        public string $player,
        public int $value,
        public \DateTimeImmutable $validFrom,
        public \DateTimeImmutable $setAt,
        public bool $resetsRating,
    ) {}

    /**
     * The entry in effect on the day: the newest decision among those already valid – the rule of
     * {@see \App\Domain\Player\CurrentClassification::effectiveOn()}.
     *
     * @param list<self> $entries of one player
     */
    public static function effectiveOn(\DateTimeImmutable $day, array $entries): ?self
    {
        $effective = null;

        foreach ($entries as $entry) {
            if ($entry->validFrom > $day) {
                continue;
            }

            if (null === $effective || [$entry->setAt, $entry->id] > [$effective->setAt, $effective->id]) {
                $effective = $entry;
            }
        }

        return $effective;
    }
}
