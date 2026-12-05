<?php

declare(strict_types=1);

namespace App\Domain\Match;

use App\Entity\AppUser;
use App\Entity\Player;
use App\Entity\TeamMatch;
use Psr\Clock\ClockInterface;

/**
 * Stores match reports (SPEC §2.2.3): the first entry by any logged-in user while the match has no
 * result, corrections by the TK at any time. The caller flushes.
 */
final readonly class MatchReporter
{
    public function __construct(
        private ClockInterface $clock,
    ) {}

    /**
     * @throws \LogicException if the match already has a result (only the TK corrects results)
     */
    public function enter(TeamMatch $match, MatchReport $report, ?AppUser $by): void
    {
        if ($match->hasResult()) {
            throw new \LogicException('The match already has a result; only the TK can change it.');
        }

        $this->apply($match, $report);
        $match->markEntered($by, $this->clock->now());
    }

    public function correct(TeamMatch $match, MatchReport $report, ?AppUser $by): void
    {
        $this->apply($match, $report);
        $match->markChangedByAdmin($by, $this->clock->now());
    }

    private function apply(TeamMatch $match, MatchReport $report): void
    {
        $format = $match->competition->format;

        foreach ([Side::Home, Side::Away] as $side) {
            foreach ($format->positions($side) as $position) {
                $match->lineUp($side, $position, $report->lineup[$position] ?? null);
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
        $match->changeInfo($report->startedAt, $report->endedAt, $report->remarks);
    }

    /**
     * @return list<Player|null>
     */
    private function players(TeamMatch $match, GameDefinition $definition, Side $side, MatchReport $report): array
    {
        if ($definition->hasFreePlayerChoice()) {
            return $report->doubles[$side->value];
        }

        $positions = Side::Home === $side ? $definition->homePositions : $definition->awayPositions;

        return array_map(static fn(string $position): ?Player => $match->lineupPlayer($side, $position), $positions);
    }
}
