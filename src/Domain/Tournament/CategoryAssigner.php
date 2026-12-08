<?php

declare(strict_types=1);

namespace App\Domain\Tournament;

use App\Domain\Player\CurrentClassification;
use App\Entity\Category;
use App\Entity\Competition;
use App\Entity\TournamentEntry;
use App\Repository\TournamentEntryRepository;
use App\Repository\TournamentGroupRepository;

/**
 * Categories of tournament entries by the categories' classification ranges (SPEC §2.3): automatically
 * (on registration and by the TK's button) unless the TK placed an entry by hand. Fixed once a round is
 * drawn.
 */
final readonly class CategoryAssigner
{
    public function __construct(
        private CurrentClassification $classifications,
        private TournamentEntryRepository $entries,
        private TournamentGroupRepository $groups,
    ) {}

    /**
     * The category whose range contains the player's current classification (null: none).
     */
    public function categoryFor(TournamentEntry $entry): ?Category
    {
        return self::categoryOf($entry->competition, $this->classification($entry));
    }

    /**
     * The tournament's category whose range contains the classification (null: none).
     */
    public static function categoryOf(Competition $tournament, ?int $value): ?Category
    {
        if (null === $value) {
            return null;
        }

        foreach ($tournament->categories as $category) {
            if ($category->coversClassification($value)) {
                return $category;
            }
        }

        return null;
    }

    public function classification(TournamentEntry $entry): ?int
    {
        return $this->classifications->of($entry->player, $entry->competition->season)?->value;
    }

    /**
     * Assigns an automatic entry (new registration) by the ranges; hand-placed entries are kept.
     */
    public function assign(TournamentEntry $entry): void
    {
        if (CategoryAssignment::Manual !== $entry->categoryAssignment) {
            $entry->assignCategory($this->categoryFor($entry), CategoryAssignment::Automatic);
        }
    }

    /**
     * "Kategorien nach Klassierung zuteilen": all automatic and unassigned entries by their current
     * classification.
     *
     * @return int entries whose category changed
     *
     * @throws TournamentImpossible
     */
    public function assignAll(Competition $tournament): int
    {
        $this->assertNotDrawn($tournament);
        $changed = 0;

        foreach ($this->entries->findBy(['competition' => $tournament]) as $entry) {
            $before = $entry->category;
            $this->assign($entry);
            $changed += $before === $entry->category ? 0 : 1;
        }

        return $changed;
    }

    /**
     * @throws TournamentImpossible
     */
    public function moveByHand(TournamentEntry $entry, ?Category $category): void
    {
        $this->assertNotDrawn($entry->competition);
        $entry->assignCategory($category, CategoryAssignment::Manual);
    }

    /**
     * @throws TournamentImpossible
     */
    public function resetToAutomatic(TournamentEntry $entry): void
    {
        $this->assertNotDrawn($entry->competition);
        $entry->assignCategory($this->categoryFor($entry), CategoryAssignment::Automatic);
    }

    /**
     * Categories are fixed once a round has groups.
     */
    public function isDrawn(Competition $tournament): bool
    {
        return null !== $this->groups->findOneByCompetition($tournament);
    }

    /**
     * @throws TournamentImpossible
     */
    private function assertNotDrawn(Competition $tournament): void
    {
        if ($this->isDrawn($tournament)) {
            throw new TournamentImpossible('categories_fixed', 'The categories are fixed once a round is drawn.');
        }
    }
}
