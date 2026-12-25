<?php

declare(strict_types=1);

namespace App\Domain\MatchDate;

use App\Domain\Notification\GroupMailer;
use App\Entity\AppUser;
use App\Entity\MatchDateProposal;
use App\Entity\Team;
use App\Entity\TeamMatch;
use App\Repository\AppUserRepository;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * E-mails about agreeing on the date of a match (SPEC §2.2.5, §2.4): a date to the players of both teams,
 * proposals and answers to the players of the other team, never to the person who caused it; the cup pairing to
 * both teams; a moved match also to the TK.
 */
final readonly class MatchDateNotifier
{
    public function __construct(
        private GroupMailer $mailer,
        private AppUserRepository $users,
        private UrlGeneratorInterface $urlGenerator,
    ) {}

    /**
     * The opponent is known ({@see PairingAnnouncement}). To the players of both teams, also the one whose entered
     * result decided the pairing: they only see here who plays whom.
     *
     * @param TranslatableMessage $round name of the round
     */
    public function paired(TeamMatch $match, TranslatableMessage $round): void
    {
        $this->send(
            self::recipients([$match->homeTeam, $match->awayTeam], null),
            $match,
            'Nächstes Cupspiel',
            'cup_pairing',
            [
                'round' => $round,
                'fixed' => $match->hasValidDate(),
                'url' => $this->url($match->hasValidDate() ? 'app_match_show' : 'app_match_dates', $match),
            ],
        );
    }

    /**
     * @param \DateTimeImmutable|null $previous the date before, null if there was none
     * @param bool $accepted a proposed date was accepted (otherwise: entered directly)
     */
    public function agreed(TeamMatch $match, ?\DateTimeImmutable $previous, AppUser $by, bool $accepted = false): void
    {
        $moved = null !== $previous && $previous->getTimestamp() !== $match->scheduledAt?->getTimestamp();
        $context = [
            'by' => $by->person->fullName,
            'accepted' => $accepted,
            'changed' => null !== $previous,
            'previous' => $moved ? $previous : null,
            'url' => $this->url('app_match_show', $match),
        ];
        $subject = match (true) {
            $moved => 'Spiel verschoben',
            null !== $previous => 'Spiellokal geändert',
            $accepted => 'Termin vereinbart',
            default => 'Termin eingetragen',
        };
        $this->send(
            self::recipients([$match->homeTeam, $match->awayTeam], $by),
            $match,
            $subject,
            'match_date_agreed',
            $context,
        );

        // The teams report a new date to the TK (WR 10); the TK's own changes need no report.
        if (null !== $previous && null !== ActingTeam::of($match, $by)) {
            $this->send($this->tk($by), $match, $subject, 'match_moved', $context);
        }
    }

    public function proposed(MatchDateProposal $proposal, AppUser $by): void
    {
        $this->sendProposal($proposal, $proposal->answeringTeam(), $by, 'Terminvorschlag', 'Verschiebungsanfrage');
    }

    public function declined(MatchDateProposal $proposal, AppUser $by): void
    {
        $this->sendProposal($proposal, $proposal->team, $by, 'Kein Termin passt', 'Verschiebung abgelehnt');
    }

    public function withdrawn(MatchDateProposal $proposal, AppUser $by): void
    {
        $this->sendProposal(
            $proposal,
            $proposal->answeringTeam(),
            $by,
            'Terminvorschlag zurückgezogen',
            'Verschiebungsanfrage zurückgezogen',
        );
    }

    /**
     * @param string $subject for a match without a date
     * @param string $rescheduling for a match to be moved
     */
    private function sendProposal(
        MatchDateProposal $proposal,
        ?Team $to,
        AppUser $by,
        string $subject,
        string $rescheduling,
    ): void {
        $subject = $proposal->match->hasValidDate() ? $rescheduling : $subject;
        $this->send(self::recipients([$to], $by), $proposal->match, $subject, 'match_date_proposal', [
            'by' => $by->person->fullName,
            'proposal' => $proposal,
            'url' => $this->url('app_match_dates', $proposal->match),
        ]);
    }

    /**
     * Everybody with the TK permission, at the address of the account.
     *
     * @return list<Address>
     */
    private function tk(AppUser $by): array
    {
        $recipients = [];

        foreach ($this->users->findBy(['tk' => true]) as $user) {
            if ($user->id->equals($by->id)) {
                continue;
            }

            $recipients[] = new Address($user->email);
        }

        return $recipients;
    }

    /**
     * @param list<Team|null> $teams
     *
     * @return list<Address>
     */
    private static function recipients(array $teams, ?AppUser $by): array
    {
        $persons = [];

        foreach ($teams as $team) {
            $persons = [...$persons, ...($team?->contactPersons() ?? [])];
        }

        return GroupMailer::recipients($persons, $by);
    }

    /**
     * @param list<Address> $recipients
     * @param array<string, mixed> $context
     */
    private function send(array $recipients, TeamMatch $match, string $subject, string $template, array $context): void
    {
        if ([] === $recipients) {
            return;
        }

        $title = sprintf('%s – %s', $match->homeTeam?->name, $match->awayTeam?->name);
        $this->mailer->send($recipients, $subject . ': ' . $title, $template, [
            ...$context,
            'title' => $title,
            'match' => $match,
        ]);
    }

    private function url(string $route, TeamMatch $match): string
    {
        return $this->urlGenerator->generate($route, ['id' => $match->id], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
