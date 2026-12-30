<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Entity\Category;
use App\Entity\TournamentEntry;
use App\Entity\TournamentGroup;
use App\Entity\TournamentRound;
use App\Entity\Venue;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The TK's draw of a tournament round per category (SPEC §2.3): proposes balanced groups (regular rounds:
 * all entries of the category; final: the qualified), lets the TK move players and set evening, venue and
 * group leader, then publishes the groups (each needs a date). Until then the groups are a draft only the TK
 * sees.
 */
final readonly class TournamentDraw
{
    public function __construct(
        private TournamentEntryRepository $entries,
        private TournamentGroupRepository $groups,
        private TournamentScoring $scoring,
        private DrawCandidates $candidates,
        private GroupArranger $arranger,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * Replaces the draft groups of the round and category with a proposal. Flushes.
     *
     * @throws TournamentImpossible
     */
    public function propose(TournamentRound $round, Category $category): void
    {
        $existing = $this->groups->findByRoundAndCategory($round, $category);
        $this->assertDraft($existing);

        foreach ($existing as $group) {
            $this->entityManager->remove($group);
        }

        $this->entityManager->flush();
        $players = $this->candidates->of($round, $category);

        if (count($players) < 2) {
            throw new TournamentImpossible('too_few_players', 'A group needs at least two players.');
        }

        $byId = [];

        foreach ($this->entries->findBy(['competition' => $round->competition, 'category' => $category]) as $entry) {
            $byId[$entry->id->toRfc4122()] = $entry;
        }

        $groups = $this->scoring->isFinal($round)
            ? [array_map(static fn(DrawPlayer $p): string => $p->entry, $players)]
            : GroupDraw::draw($players);

        foreach ($groups as $index => $ids) {
            $group = new TournamentGroup(
                $round,
                $category,
                $this->scoring->isFinal($round) ? 'Final' : self::groupName($index),
            );

            foreach ($ids as $id) {
                $group->add($byId[$id]);
            }

            $this->entityManager->persist($group);
        }

        $this->entityManager->flush();
    }

    /**
     * Moves a player to another group of the same draft round and category (or into a group, e.g. a
     * player qualifying for the final by lot).
     *
     * @throws TournamentImpossible
     */
    public function move(TournamentEntry $entry, TournamentGroup $to): void
    {
        $groups = $this->groups->findByRoundAndCategory($to->round, $to->category);
        $this->assertDraft($groups);

        if (null !== $to->membership($entry)) {
            return;
        }

        foreach ($groups as $group) {
            $group->remove($entry);
        }

        $to->add($entry);
        $this->arranger->sortByStrength($to);
    }

    public function removeFromRound(TournamentEntry $entry, TournamentGroup $group): void
    {
        $this->assertDraft([$group]);
        $group->remove($entry);
    }

    /**
     * Deletes a draft group, e.g. when fewer players are available than proposed: its players are in no group
     * of the round until the TK places them, the remaining groups are numbered without a gap (names given by the
     * TK stay). The caller flushes.
     *
     * @throws TournamentImpossible
     */
    public function deleteGroup(TournamentGroup $group): void
    {
        $groups = $this->groups->findByRoundAndCategory($group->round, $group->category);
        $this->assertDraft($groups);
        $this->entityManager->remove($group);

        if ($this->scoring->isFinal($group->round)) {
            return;
        }

        $numbered = array_values(array_filter(
            $groups,
            static fn(TournamentGroup $other): bool => (
                !$other->id->equals($group->id)
                && 1 === preg_match('/^Gruppe \d+$/', $other->name)
            ),
        ));

        foreach ($numbered as $index => $other) {
            $other->rename(self::groupName($index));
        }
    }

    /**
     * Also after publishing. The caller flushes.
     *
     * @throws TournamentImpossible
     */
    public function rename(TournamentGroup $group, string $name): void
    {
        $name = trim($name);

        if ('' === $name || mb_strlen($name) > TournamentGroup::MAX_NAME_LENGTH) {
            throw new TournamentImpossible('invalid_name', 'A group needs a name of at most 50 characters.');
        }

        $group->rename($name);
    }

    public function schedule(
        TournamentGroup $group,
        ?\DateTimeImmutable $at,
        ?Venue $venue,
        ?TournamentEntry $leader,
    ): void {
        if (null === $at && $group->isPublished()) {
            throw new TournamentImpossible('date_required', 'A published group needs a date.');
        }

        $group->schedule($at, $venue, $leader);
    }

    /**
     * Publishes the round's groups of the category: public, results can be entered.
     *
     * @throws TournamentImpossible
     */
    public function publish(TournamentRound $round, Category $category): void
    {
        $groups = $this->groups->findByRoundAndCategory($round, $category);

        if ([] === $groups) {
            throw new TournamentImpossible('nothing_to_publish', 'There are no groups to publish.');
        }

        foreach ($groups as $group) {
            if (null === $group->scheduledAt) {
                throw new TournamentImpossible('undated', 'Every group needs a date before publishing.');
            }
        }

        foreach ($groups as $group) {
            $group->publish($this->clock->now());
        }
    }

    private static function groupName(int $index): string
    {
        return 'Gruppe ' . ($index + 1);
    }

    /**
     * @param list<TournamentGroup> $groups
     *
     * @throws TournamentImpossible
     */
    private function assertDraft(array $groups): void
    {
        foreach ($groups as $group) {
            if ($group->isPublished()) {
                throw new TournamentImpossible('published', 'The round is published.');
            }
        }
    }
}
