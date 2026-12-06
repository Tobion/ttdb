<?php

declare(strict_types=1);

namespace App\Form\Match;

use App\Domain\Cup\CupAdvancement;
use App\Domain\Match\Forfeit;
use App\Domain\Match\MatchScheduler;
use App\Entity\AppUser;
use App\Entity\TeamMatch;
use App\Entity\Venue;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The TK section of the match edit page ({@see MatchAdminType}): date/time/venue (with schedule
 * history), public note and status (forfeit, postponed, …).
 */
final readonly class MatchAdminChanges
{
    public function __construct(
        private MatchScheduler $scheduler,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
        private CupAdvancement $cupAdvancement,
    ) {}

    /**
     * Applies the submitted TK changes (with the error on the form if they can't be applied); a status
     * change moves cup winners on. The caller flushes.
     */
    public function apply(TeamMatch $match, MatchAdminData $data, FormInterface $form, ?AppUser $by): AdminChangeResult
    {
        if (MatchAdminData::STATUS_RESULT === $data->status && $match->games->isEmpty()) {
            $form->get('status')->addError(new FormError($this->translator->trans(
                'match.no_result_to_restore',
                [],
                'validators',
            )));

            return AdminChangeResult::Rejected;
        }

        $this->scheduler->reschedule($match, $data->scheduledAt, $data->venue, $by);
        $match->changePublicNote($data->publicNote);

        if ($data->status !== MatchAdminData::fromMatch($match)->status) {
            match ($data->status) {
                MatchAdminData::STATUS_RESULT => $match->restoreFromGames(),
                MatchAdminData::STATUS_SCHEDULED => $match->removeResult(),
                MatchAdminData::STATUS_POSTPONED => $match->postpone(),
                MatchAdminData::STATUS_CANCELLED => $match->cancel(),
                MatchAdminData::STATUS_FORFEIT_HOME => $match->forfeit(Forfeit::Home),
                MatchAdminData::STATUS_FORFEIT_AWAY => $match->forfeit(Forfeit::Away),
                default => $match->forfeit(Forfeit::Both),
            };
        }

        $match->markChangedByAdmin($by, $this->clock->now());

        return $this->cupAdvancement->afterResultChange($match)
            ? AdminChangeResult::Applied
            : AdminChangeResult::AppliedBracketUnchanged;
    }

    /**
     * Venues to choose from: those of both clubs plus the current one.
     *
     * @return list<Venue>
     */
    public static function venues(TeamMatch $match): array
    {
        $venues = [];

        foreach ([$match->homeTeam, $match->awayTeam] as $team) {
            foreach ($team?->club->venues ?? [] as $venue) {
                $venues[$venue->id->toRfc4122()] = $venue;
            }
        }

        if (null !== $match->venue) {
            $venues[$match->venue->id->toRfc4122()] = $match->venue;
        }

        return array_values($venues);
    }
}
