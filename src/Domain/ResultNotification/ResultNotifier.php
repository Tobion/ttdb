<?php

declare(strict_types=1);

namespace App\Domain\ResultNotification;

use App\Domain\Match\Forfeit;
use App\Domain\Notification\GroupMailer;
use App\Domain\Tournament\TournamentScoring;
use App\Entity\AppUser;
use App\Entity\Season;
use App\Entity\TeamMatch;
use App\Entity\TournamentGroup;
use App\Query\MatchReportQuery;
use App\Query\TournamentView;
use Psr\Clock\ClockInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Tells the captains (without a captain: the team's players) that the result of their match is entered, and the
 * players of a tournament group that it is complete (SPEC §2.2.3, §2.3) – information only, there is nothing to
 * confirm. Whoever entered the result gets no e-mail; nobody does once the season is over. Called after the result
 * is stored: a failed sending is logged and doesn't affect it.
 */
final readonly class ResultNotifier
{
    public function __construct(
        private MatchReportQuery $reports,
        private TournamentView $tournaments,
        private TournamentScoring $scoring,
        private GroupMailer $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private ClockInterface $clock,
    ) {}

    /**
     * The first entry of a match's result (not a change or correction).
     */
    public function matchEntered(TeamMatch $match, ?AppUser $by): void
    {
        $recipients = GroupMailer::recipients([
            ...($match->homeTeam?->contactPersons() ?? []),
            ...($match->awayTeam?->contactPersons() ?? []),
        ], $by);

        if ([] === $recipients || $this->isOver($match->competition->season)) {
            return;
        }

        $title = sprintf(
            '%s – %s %d:%d',
            $match->homeTeam?->name,
            $match->awayTeam?->name,
            $match->homeGames,
            $match->awayGames,
        );

        $this->mailer->send($recipients, 'Resultat eingetragen: ' . $title, 'result_entered', [
            'title' => $title,
            'report' => $this->reports->forMatch($match),
            'forfeit' => match ($match->forfeit) {
                Forfeit::Home => 'Forfait der Heimmannschaft',
                Forfeit::Away => 'Forfait der Gastmannschaft',
                Forfeit::Both => 'Forfait beider Mannschaften',
                null => null,
            },
            'url' => $this->url('app_match_show', ['id' => $match->id]),
        ]);
    }

    /**
     * The save that completed a tournament group for the first time.
     *
     * @param AppUser|null $by whose save completed it
     */
    public function groupCompleted(TournamentGroup $group, ?AppUser $by): void
    {
        $players = [];

        foreach ($group->entries as $membership) {
            $players[] = $membership->entry->player->person;
        }

        $recipients = GroupMailer::recipients($players, $by);

        if ([] === $recipients || $this->isOver($group->round->competition->season)) {
            return;
        }

        $title = sprintf('%s, %s', $group->category->name, $group->name);

        $this->mailer->send(
            $recipients,
            sprintf('Resultate vollständig: %s vom %s', $title, $group->scheduledAt?->format('d.m.Y')),
            'group_completed',
            [
                'title' => $title,
                'group' => $group,
                'view' => $this->tournaments->group($group),
                'final' => $this->scoring->isFinal($group->round),
                'url' => $this->url('app_tournament_group', ['id' => $group->id]),
            ],
        );
    }

    private function isOver(Season $season): bool
    {
        return $season->endsOn < $this->clock->now()->setTime(hour: 0, minute: 0);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function url(string $route, array $parameters = []): string
    {
        return $this->urlGenerator->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
