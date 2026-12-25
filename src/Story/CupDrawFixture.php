<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Cup\CupDraw;
use App\Domain\Match\MatchReporter;
use App\Domain\Match\MatchScheduler;
use App\Entity\Category;
use App\Repository\TeamMatchRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cup draw of the development data ({@see AppStory}): category A drawn, published and its first round
 * played; category B drawn as a draft (only the TK sees it).
 */
final readonly class CupDrawFixture
{
    public function __construct(
        private CupDraw $draw,
        private TeamMatchRepository $matches,
        private MatchScheduler $scheduler,
        private MatchReporter $reporter,
        private EntityManagerInterface $entityManager,
    ) {}

    public function create(Category $published, Category $draft): void
    {
        foreach ([$published, $draft] as $category) {
            $this->draw->seedByPoints($category);
            $this->entityManager->flush();
            $this->draw->build($category);
        }

        $published->changeRoundDeadline(1, new \DateTimeImmutable('2027-10-29'));
        $published->changeRoundDeadline(2, new \DateTimeImmutable('2027-12-17'));
        $this->draw->publish($published);
        $firstRound = $this->matches->findBy(['category' => $published, 'cupRound' => 1], ['bracketSlot' => 'ASC']);
        $date = new \DateTimeImmutable('2027-09-20 19:30');

        foreach ($firstRound as $index => $match) {
            $this->scheduler->reschedule(
                $match,
                $date->modify(sprintf('+%d days', $index)),
                $match->homeTeam?->venue,
                null,
            );
            $this->entityManager->flush();
            $this->reporter->enter($match, RandomMatchReports::random($match), null);
            $this->entityManager->flush();
        }

        // Second round, not played yet: dated except the last match, whose teams still have to arrange the date.
        foreach ($this->matches->findBy(['category' => $published, 'cupRound' => 2]) as $index => $match) {
            if (null === $match->homeTeam || null === $match->awayTeam || 1 === $index) {
                continue;
            }

            $this->scheduler->reschedule(
                $match,
                new \DateTimeImmutable('2027-11-15 19:30')->modify(sprintf('+%d days', $index)),
                $match->homeTeam->venue,
                null,
            );
        }

        $this->entityManager->flush();
    }
}
