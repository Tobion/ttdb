<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentGroupEntry;

/**
 * Puts the players of a draft group in order of strength again after the TK moved one (SPEC §2.3): the order of
 * the games goes by the positions ({@see FairGameOrder}). The caller flushes.
 */
final readonly class GroupArranger
{
    public function __construct(
        private DrawCandidates $candidates,
    ) {}

    /**
     * Strongest first; players of equal strength keep their order, those the draw doesn't know (moved into the
     * final by lot) come last.
     */
    public function sortByStrength(TournamentGroup $group): void
    {
        $strengths = [];

        foreach ($this->candidates->of($group->round, $group->category) as $player) {
            $strengths[$player->entry] = $player->strength;
        }

        $entries = self::entries($group);
        usort(
            $entries,
            static fn(TournamentEntry $a, TournamentEntry $b): int => (
                ($strengths[$b->id->toRfc4122()] ?? -1) <=> ($strengths[$a->id->toRfc4122()] ?? -1)
            ),
        );
        $group->sortPlayers($entries);
    }

    /**
     * @return list<TournamentEntry> by position
     */
    private static function entries(TournamentGroup $group): array
    {
        return array_map(
            static fn(TournamentGroupEntry $membership): TournamentEntry => $membership->entry,
            $group->byPosition(),
        );
    }
}
