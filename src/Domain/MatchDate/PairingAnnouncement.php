<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Domain\Cup\BracketBuilder;
use App\Domain\Cup\CupBracket;
use App\Domain\Match\MatchStatus;
use App\Entity\Category;
use App\Entity\TeamMatch;
use App\Repository\TeamMatchRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Tells two cup teams by e-mail that they play each other and have to arrange the date, once per pairing (SPEC §2.4):
 * when the bracket is published and when a result moves a team on. Not for semi-finals, final and match for 3rd
 * place, which the TK organises. Called after the change is stored.
 */
final readonly class PairingAnnouncement
{
    /** Semi-finals and final. */
    private const int ROUNDS_OF_THE_TK = 2;

    public function __construct(
        private TeamMatchRepository $matches,
        private MatchDateNotifier $notifier,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {}

    /**
     * All pairings known from the start: the first round, and the second where both teams have a bye.
     */
    public function bracketPublished(Category $category): void
    {
        $bracket = $this->matches->findBracket($category);

        foreach ($bracket as $match) {
            $this->announce($match, self::rounds($bracket));
        }
    }

    /**
     * The match the winner moved on to, if its opponent is known too.
     */
    public function resultChanged(TeamMatch $match): void
    {
        if (null === $match->category || null === $match->cupRound || null === $match->bracketSlot) {
            return;
        }

        $nextRound = $match->cupRound + 1;
        [$nextSlot] = BracketBuilder::nextSlot($match->bracketSlot);
        $bracket = $this->matches->findBracket($match->category);
        $next = array_find(
            $bracket,
            static fn(TeamMatch $other): bool => $other->cupRound === $nextRound && $other->bracketSlot === $nextSlot,
        );

        if (null !== $next) {
            $this->announce($next, self::rounds($bracket));
        }
    }

    private function announce(TeamMatch $match, int $rounds): void
    {
        $round = $match->cupRound ?? $rounds;

        if ($round > ($rounds - self::ROUNDS_OF_THE_TK) || !$this->isDue($match)) {
            return;
        }

        // Locked, so two saves at the same time send one e-mail.
        $due = $this->entityManager->wrapInTransaction(function () use ($match): bool {
            $this->entityManager->refresh($match, LockMode::PESSIMISTIC_WRITE);

            if (!$this->isDue($match)) {
                return false;
            }

            $match->markPairingAnnounced($this->clock->now());

            return true;
        });

        if ($due) {
            $this->notifier->paired($match, CupBracket::roundName($round, $rounds));
        }
    }

    private function isDue(TeamMatch $match): bool
    {
        return (
            null === $match->pairingAnnouncedAt
            && null !== $match->homeTeam
            && null !== $match->awayTeam
            && $match->isPublic()
            && in_array($match->status, [MatchStatus::Scheduled, MatchStatus::Postponed], strict: true)
            && $match->competition->season->endsOn >= $this->clock->now()->setTime(hour: 0, minute: 0)
        );
    }

    /**
     * @param list<TeamMatch> $bracket
     */
    private static function rounds(array $bracket): int
    {
        return max([0, ...array_map(static fn(TeamMatch $match): int => $match->cupRound ?? 0, $bracket)]);
    }
}
