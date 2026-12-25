<?php

declare(strict_types=1);

namespace App\Domain\Match;

use App\Domain\Cup\CupAdvancement;
use App\Entity\AppUser;
use App\Entity\Player;
use App\Entity\TeamMatch;
use Psr\Clock\ClockInterface;

/**
 * Stores match reports (SPEC §2.2.3): the first entry by one of the {@see MatchParticipants} while the match has no
 * result, changes by the user who entered it within 30 minutes, corrections by the TK at any time. The
 * caller flushes.
 */
final readonly class MatchReporter
{
    public function __construct(
        private ClockInterface $clock,
        private MatchScheduler $scheduler,
        private CupAdvancement $cupAdvancement,
    ) {}

    /**
     * @return bool false if a cup winner couldn't be moved on (the next match already has a result)
     *
     * @throws \LogicException if the match already has a result (only the TK corrects results)
     */
    public function enter(TeamMatch $match, MatchReport $report, ?AppUser $by): bool
    {
        if ($match->hasResult()) {
            throw new \LogicException('The match already has a result; only the TK can change it.');
        }

        $this->apply($match, $report, $by);
        $match->markEntered($by, $this->clock->now());

        return $this->cupAdvancement->afterResultChange($match);
    }

    /**
     * The user who entered the report changes it within 30 minutes ({@see TeamMatch::amendableUntil()}); the
     * entry time stays, so the window doesn't restart.
     *
     * @return bool false if a cup winner couldn't be moved on (the next match already has a result)
     *
     * @throws \LogicException if the user may not change the report (any more)
     */
    public function amend(TeamMatch $match, MatchReport $report, AppUser $by): bool
    {
        if (!$match->isAmendableBy($by, $this->clock->now())) {
            throw new \LogicException('Only the user who entered the report can change it, within 30 minutes.');
        }

        $this->apply($match, $report, $by);

        return $this->cupAdvancement->afterResultChange($match);
    }

    /**
     * @return bool false if a cup winner couldn't be moved on (the next match already has a result)
     */
    public function correct(TeamMatch $match, MatchReport $report, ?AppUser $by): bool
    {
        $this->apply($match, $report, $by);
        $match->markChangedByAdmin($by, $this->clock->now());

        return $this->cupAdvancement->afterResultChange($match);
    }

    private function apply(TeamMatch $match, MatchReport $report, ?AppUser $by): void
    {
        // The date it was actually played (SPEC §2.2.3) – a change is kept in the schedule history.
        if (null !== $report->playedAt) {
            $this->scheduler->reschedule($match, $report->playedAt, $match->venue, $by);
        }

        // A team did not turn up: forfeit, without lineup and games (SPEC §2.2).
        if (null !== $report->noShow) {
            $match->removeResult();
            $match->forfeit($report->noShow);
            $match->changeRemarks($report->remarks);

            return;
        }

        $format = $match->competition->format;

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $position) {
                if (!array_key_exists($position, $report->lineup)) {
                    $match->leavePositionEmpty($side, $position);

                    continue;
                }

                $match->lineUp($side, $position, $report->lineup[$position]);
            }
        }

        foreach ($format->games() as $definition) {
            $result = $report->games[$definition->number] ?? throw new \InvalidArgumentException(sprintf(
                'The result of game %d is missing.',
                $definition->number,
            ));
            $match->recordGame(
                $definition,
                $result,
                $this->players($match, $definition, Side::Home, $report),
                $this->players($match, $definition, Side::Away, $report),
            );
        }

        $match->complete();
        $match->changeRemarks($report->remarks);
    }

    /**
     * @return list<Player|null> without the players who did not appear
     */
    private function players(TeamMatch $match, GameDefinition $definition, Side $side, MatchReport $report): array
    {
        if ($definition->hasFreePlayerChoice()) {
            return $report->doubles[$side->value];
        }

        $positions = Side::Home === $side ? $definition->homePositions : $definition->awayPositions;

        $players = [];

        foreach ($positions as $position) {
            if ($match->isPositionEmpty($side, $position)) {
                continue;
            }

            $players[] = $match->lineupPlayer($side, $position);
        }

        return $players;
    }
}
